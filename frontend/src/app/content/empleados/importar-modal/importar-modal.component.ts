import { NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Output } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { saveBlob } from '../../../utils/download';
import { IMPORT_TEMPLATE, ParsedLine, parseEmployeeImport } from '../../../utils/employee-import';
import { errorMessage } from '../../../utils/error-message';
import { ModalComponent } from '../../shippets/modal/modal.component';

/**
 * Carga masiva: se pegan las columnas desde Excel (o se sube un CSV) con
 * nombre, apellidos y sueldo opcional (M:9500 mensual, D:450 diario). Muestra
 * una vista previa con errores antes de crear a nadie.
 *
 *   <app-importar-modal *ngIf="abierto" (closed)="..." (imported)="onImported($event)"></app-importar-modal>
 */
@Component({
  selector: 'app-importar-modal',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, ModalComponent],
  templateUrl: './importar-modal.component.html',
  styleUrl: './importar-modal.component.css',
})
export class ImportarModalComponent {
  @Output() closed = new EventEmitter<void>();
  @Output() imported = new EventEmitter<{ created: number; pending: number }>();

  text = new FormControl('', { nonNullable: true });
  lines: ParsedLine[] = [];
  saving = false;

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.text.valueChanges.subscribe((value) => (this.lines = parseEmployeeImport(value)));
  }

  get errorCount(): number {
    return this.lines.filter((line) => line.errors.length).length;
  }

  get canImport(): boolean {
    return this.lines.length > 0 && this.errorCount === 0 && !this.saving;
  }

  loadFile(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) {
      return;
    }
    if (!/\.(csv|txt)$/i.test(file.name)) {
      this.toast.warning(
        'Guarda el archivo de Excel como CSV (Archivo → Guardar como → CSV) o copia y pega las columnas.',
        { title: 'Formato no compatible' },
      );
      return;
    }
    file.text().then((content) => this.text.setValue(content));
  }

  downloadTemplate(): void {
    saveBlob(new Blob([IMPORT_TEMPLATE], { type: 'text/csv;charset=utf-8' }), 'plantilla-empleados.csv');
  }

  salaryLabel(line: ParsedLine): string {
    const { salary, salary_period } = line.row;
    if (salary === null) {
      return '—';
    }
    const amount = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(salary);
    return `${amount} ${salary_period === 'monthly' ? 'mensual' : 'diario'}`;
  }

  saveImport(): void {
    this.saving = true;
    const done = this.dialog.processing();
    this.empleadoService.importEmployees(this.lines.map((line) => line.row)).subscribe({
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
