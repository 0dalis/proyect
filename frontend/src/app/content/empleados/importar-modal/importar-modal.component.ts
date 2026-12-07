import { NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnInit, Output } from '@angular/core';
import { FormControl, FormsModule, ReactiveFormsModule } from '@angular/forms';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService, ImportResult } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { saveBlob } from '../../../utils/download';
import {
  IMPORT_COLUMNS,
  IMPORT_MAX_BYTES,
  IMPORT_MAX_ROWS,
  ImportCatalogs,
  importTemplate,
  looksLikeText,
  ParsedLine,
  parseEmployeeImport,
} from '../../../utils/employee-import';
import { errorMessage } from '../../../utils/error-message';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { ModalComponent } from '../../shippets/modal/modal.component';

/** Tipos que el navegador reporta para un CSV (Excel en Windows usa el de Excel; algunos no reportan ninguno). */
const CSV_MIME_TYPES = ['', 'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'text/x-csv'];

/**
 * Carga masiva: se pegan las columnas desde Excel (o se sube un CSV). Solo
 * nombre y apellidos son obligatorios; con oficina, área, turno y tipo el
 * empleado entra ya organizado. Muestra una vista previa con errores antes de
 * crear a nadie. El archivo se lee aquí como texto: nada se sube tal cual y el
 * backend vuelve a validar cada campo.
 *
 *   <app-importar-modal *ngIf="abierto" [catalogs]="{ offices, areas, shifts }"
 *     (closed)="..." (imported)="onImported($event)"></app-importar-modal>
 */
@Component({
  selector: 'app-importar-modal',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, FormsModule, ModalComponent, HelpTipComponent],
  templateUrl: './importar-modal.component.html',
  styleUrl: './importar-modal.component.css',
})
export class ImportarModalComponent implements OnInit {
  @Input() catalogs: ImportCatalogs = { offices: [], areas: [], shifts: [] };
  @Output() closed = new EventEmitter<void>();
  @Output() imported = new EventEmitter<ImportResult>();

  readonly columns = IMPORT_COLUMNS;
  readonly maxRows = IMPORT_MAX_ROWS;
  text = new FormControl('', { nonNullable: true });
  lines: ParsedLine[] = [];
  /** Dar la app a quienes traigan correo y queden organizados. */
  appAccess = false;
  saving = false;

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.text.valueChanges.subscribe((value) => (this.lines = parseEmployeeImport(value, this.catalogs)));
  }

  get errorCount(): number {
    return this.lines.filter((line) => line.errors.length).length;
  }

  get completeCount(): number {
    return this.lines.filter((line) => line.complete).length;
  }

  get withEmailCount(): number {
    return this.lines.filter((line) => line.complete && line.row.email).length;
  }

  get tooMany(): boolean {
    return this.lines.length > IMPORT_MAX_ROWS;
  }

  get canImport(): boolean {
    return this.lines.length > 0 && !this.tooMany && this.errorCount === 0 && !this.saving;
  }

  /** Solo texto CSV: ni Excel (.xlsx), ni binarios renombrados, ni archivos enormes. */
  loadFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = ''; // permite volver a elegir el mismo archivo tras corregirlo
    if (!file) {
      return;
    }
    if (!/\.(csv|txt)$/i.test(file.name) || !CSV_MIME_TYPES.includes(file.type)) {
      this.toast.warning(
        'Guarda el archivo de Excel como CSV (Archivo → Guardar como → CSV UTF-8) o copia y pega las columnas.',
        { title: 'Formato no compatible' },
      );
      return;
    }
    if (file.size > IMPORT_MAX_BYTES) {
      this.toast.warning(`El archivo pesa más de 1 MB. Súbelo en partes de hasta ${IMPORT_MAX_ROWS} empleados.`, {
        title: 'Archivo muy grande',
      });
      return;
    }
    file.text().then((content) => {
      if (!looksLikeText(content)) {
        this.toast.warning('El archivo no parece un CSV de texto. Descarga la plantilla y guárdala como CSV.', {
          title: 'Archivo no válido',
        });
        return;
      }
      this.text.setValue(content);
    });
  }

  downloadTemplate(): void {
    saveBlob(new Blob([importTemplate(this.catalogs)], { type: 'text/csv;charset=utf-8' }), 'plantilla-empleados.csv');
  }

  salaryLabel(line: ParsedLine): string {
    const { salary, salary_period } = line.row;
    if (salary === null) {
      return '—';
    }
    const amount = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(salary);
    const periods: Record<string, string> = { monthly: 'mensual', biweekly: 'quincenal', weekly: 'semanal', daily: 'diario' };
    return `${amount} ${periods[salary_period ?? ''] ?? ''}`;
  }

  saveImport(): void {
    this.saving = true;
    const done = this.dialog.processing();
    this.empleadoService.importEmployees(this.lines.map((line) => line.row), this.appAccess).subscribe({
      next: (result) => {
        done();
        this.saving = false;
        this.imported.emit(result);
      },
      error: (e) => {
        done();
        this.saving = false;
        this.toast.error(errorMessage(e));
      },
    });
  }
}
