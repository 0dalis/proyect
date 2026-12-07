import { NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { forkJoin } from 'rxjs';
import { Area, Employee, Office, Shift } from '../../models';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService, OrganizeRow } from '../../services/empleado.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';

type EmploymentType = 'permanent' | 'temporary';

interface RowDraft {
  employee: Employee;
  selected: boolean;
  office_id: number | null;
  shift_id: number | null;
  area_id: number | null;
  employment_type: EmploymentType | null;
  contract_ends_on: string;
  app_access: boolean;
  email: string;
  /** Antigüedad real (si ya trabajaba antes del sistema) y puesto; opcionales. */
  hired_on: string;
  position: string;
}

/**
 * Después de la carga masiva: se seleccionan varios empleados y se les asigna
 * oficina, turno (de esa oficina), área y tipo de una vez; cada quien puede
 * tener o no la app con su correo. Al terminar se regresa a Empleados.
 * La cuadrícula usa ngModel: cada fila es un borrador editable, no un formulario.
 */
@Component({
  selector: 'app-organizar',
  standalone: true,
  imports: [NgIf, NgFor, FormsModule, RouterLink, PageHeaderComponent, SkeletonComponent, HelpTipComponent],
  templateUrl: './organizar.component.html',
  styleUrl: './organizar.component.css',
})
export class OrganizarComponent implements OnInit {
  loading = true;
  /** Tope del selector de ingreso: no puede ser futuro. */
  readonly today = new Date().toLocaleDateString('en-CA');
  saving = false;
  rows: RowDraft[] = [];
  offices: Office[] = [];
  shifts: Shift[] = [];
  areas: Area[] = [];

  /** Valores para aplicar a los seleccionados. */
  bulk = {
    office_id: null as number | null,
    shift_id: null as number | null,
    area_id: null as number | null,
    employment_type: null as EmploymentType | null,
    contract_ends_on: '',
  };

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
    private router: Router,
  ) {}

  get selectedCount(): number {
    return this.rows.filter((r) => r.selected).length;
  }

  get readyCount(): number {
    return this.rows.filter((r) => this.isReady(r)).length;
  }

  /** Con uno solo no hace falta aplicar en bloque. */
  get showBulk(): boolean {
    return this.selectedCount >= 2 || this.allSelected;
  }

  get allSelected(): boolean {
    return this.rows.length > 0 && this.rows.every((r) => r.selected);
  }

  ngOnInit(): void {
    this.loadRows();
  }

  loadRows(): void {
    forkJoin({
      pending: this.empleadoService.pendingSetup(),
      catalogos: this.empleadoService.catalogos(),
    }).subscribe({
      next: ({ pending, catalogos }) => {
        this.offices = catalogos.offices;
        this.shifts = catalogos.shifts;
        this.areas = catalogos.areas;
        this.rows = pending.employees.map((employee) => this.toDraft(employee));
        // Con una sola oficina, se propone de una vez
        if (this.offices.length === 1) {
          this.bulk.office_id = this.offices[0].id;
        }
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  shiftsOf(officeId: number | null): Shift[] {
    return this.shifts.filter((s) => s.office_id === Number(officeId));
  }

  toggleAll(checked: boolean): void {
    this.rows.forEach((r) => (r.selected = checked));
  }

  onBulkOffice(): void {
    this.bulk.shift_id = this.shiftsOf(this.bulk.office_id)[0]?.id ?? null;
  }

  /** Copia oficina, turno, área y tipo a los seleccionados (solo lo que se eligió). */
  applyToSelected(): void {
    const { office_id, shift_id, area_id, employment_type, contract_ends_on } = this.bulk;
    for (const row of this.rows.filter((r) => r.selected)) {
      if (office_id) {
        row.office_id = Number(office_id);
        row.shift_id = shift_id ? Number(shift_id) : null;
      }
      if (area_id) {
        row.area_id = Number(area_id);
      }
      if (employment_type) {
        row.employment_type = employment_type;
        if (employment_type === 'temporary' && contract_ends_on) {
          row.contract_ends_on = contract_ends_on;
        }
      }
    }
    this.toast.info(`Aplicado a ${this.selectedCount} empleados. Revisa y guarda.`, {
      icon: 'ui-checks',
    });
  }

  onRowOffice(row: RowDraft): void {
    this.unselect(row);
    row.shift_id = this.shiftsOf(row.office_id)[0]?.id ?? null;
  }

  /** Un cambio individual lo saca del bloque para que "Aplicar" no lo pise. */
  unselect(row: RowDraft): void {
    row.selected = false;
  }

  isReady(row: RowDraft): boolean {
    return (
      !!row.office_id &&
      !!row.shift_id &&
      !!row.area_id &&
      !!row.employment_type &&
      (row.employment_type !== 'temporary' || !!row.contract_ends_on) &&
      (!row.app_access || /^\S+@\S+\.\S+$/.test(row.email.trim()))
    );
  }

  /** Guarda los que ya están completos; los demás siguen pendientes. */
  saveRows(): void {
    const ready = this.rows.filter((r) => this.isReady(r));
    if (!ready.length) {
      return;
    }
    const payload: OrganizeRow[] = ready.map((r) => ({
      id: r.employee.id,
      office_id: Number(r.office_id),
      shift_id: Number(r.shift_id),
      area_id: Number(r.area_id),
      employment_type: r.employment_type!,
      contract_ends_on: r.employment_type === 'temporary' ? r.contract_ends_on : null,
      app_access: r.app_access,
      email: r.app_access ? r.email.trim() : null,
      hired_on: r.hired_on || null,
      position: r.position.trim() || null,
    }));
    this.saving = true;
    const done = this.dialog.processing();
    this.empleadoService.organize(payload).subscribe({
      next: (result) => {
        done();
        this.saving = false;
        this.toast.success(
          `${result.organized} organizados` +
            (result.with_app ? ` · ${result.with_app} con acceso a la app` : '') +
            '.',
          { title: 'Empleados listos', icon: 'people-fill' },
        );
        if (result.pending === 0) {
          this.router.navigate(['/panel/empleados']);
          return;
        }
        const saved = new Set(payload.map((p) => p.id));
        this.rows = this.rows.filter((r) => !saved.has(r.employee.id));
      },
      error: (e) => {
        done();
        this.saving = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  private toDraft(employee: Employee): RowDraft {
    return {
      employee,
      selected: false,
      office_id: employee.office_id ?? null,
      shift_id: employee.shift_id ?? null,
      area_id: employee.area_id ?? null,
      employment_type: employee.employment_type ?? null,
      contract_ends_on: employee.contract_ends_on?.slice(0, 10) ?? '',
      app_access: false,
      email: employee.email ?? '',
      hired_on: employee.hired_on?.slice(0, 10) ?? '',
      position: employee.position ?? '',
    };
  }
}
