import { NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { RouterLink } from '@angular/router';
import { catchError, finalize, from, Observable, switchMap, tap, throwError } from 'rxjs';
import { EmployeeDetail } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { Catalogos, EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { STATUS_LABELS } from '../../../utils/labels';
import { ImageUploadComponent } from '../../shippets/image-upload/image-upload.component';
import { InlineFieldComponent, InlineOption } from '../../shippets/inline-field/inline-field.component';

/**
 * Ficha del empleado: foto, avisos y campos editables en su lugar.
 *   <app-detalle-datos [employee]="e" [catalogos]="c" [canEdit]="..." [canPayroll]="..."
 *     (updated)="..." (photoChanged)="e.photo_url = $event"></app-detalle-datos>
 */
@Component({
  selector: 'app-detalle-datos',
  standalone: true,
  imports: [NgIf, NgFor, RouterLink, InlineFieldComponent, ImageUploadComponent],
  templateUrl: './datos.component.html',
})
export class DetalleDatosComponent implements OnChanges {
  @Input() employee!: EmployeeDetail;
  @Input() catalogos: Catalogos = { offices: [], shifts: [], areas: [] };
  @Input() canEdit = false;
  @Input() canPayroll = false;
  /** Ficha recortada; "Ver completo" la despliega */
  expanded = false;
  @Output() updated = new EventEmitter<void>();
  @Output() photoChanged = new EventEmitter<string | null>();

  labels = STATUS_LABELS;
  uploadingPhoto = false;

  areaOptions: InlineOption[] = [];
  officeOptions: InlineOption[] = [];
  shiftOptions: InlineOption[] = [];
  /** Select de estatus abierto (en el encabezado de la ficha). */
  isStatusOpen = false;
  workModeOptions: InlineOption[] = [
    { value: 'onsite', label: 'Presencial (con geocerca)' },
    { value: 'remote', label: 'Home office permanente' },
  ];
  employmentOptions: InlineOption[] = [
    { value: 'permanent', label: 'Planta' },
    { value: 'temporary', label: 'Temporal' },
  ];
  salaryPeriodOptions: InlineOption[] = [
    { value: 'daily', label: 'Diario' },
    { value: 'weekly', label: 'Semanal' },
    { value: 'biweekly', label: 'Quincenal' },
    { value: 'monthly', label: 'Mensual' },
  ];

  /** Una función por campo, para que el binding [save] no cambie en cada ciclo. */
  private saveFns = new Map<string, (value: string) => Observable<unknown>>();

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  get initials(): string {
    const e = this.employee;
    return `${e.first_name.charAt(0)}${e.last_name.charAt(0)}`.toUpperCase();
  }

  get shiftDisplay(): string | null {
    const s = this.employee.shift;
    return s ? `${s.name} (${s.starts_at.slice(0, 5)}–${s.ends_at.slice(0, 5)})` : null;
  }

  get salaryDisplay(): string | null {
    return this.employee.salary ? '$' + Number(this.employee.salary).toLocaleString('es-MX') : null;
  }

  ngOnChanges(): void {
    const { offices, shifts, areas } = this.catalogos;
    this.areaOptions = areas.map((a) => ({ value: a.id, label: a.name }));
    this.officeOptions = offices.map((o) => ({ value: o.id, label: o.name }));
    this.shiftOptions = shifts
      .filter((s) => s.office_id === this.employee?.office_id)
      .map((s) => ({ value: s.id, label: `${s.name} (${s.starts_at.slice(0, 5)}–${s.ends_at.slice(0, 5)})` }));
  }

  /** Devuelve la función que guarda un campo; app-inline-field la llama. */
  /**
   * Cambios de estatus permitidos:
   *  activo → inactivo (suspendido) o baja · inactivo → activo (si el perfil está completo) o baja · baja → reactivar.
   * Activar revisa en el backend que haya lugar en el plan.
   */
  trackByValue = (_: number, o: { value: string }) => o.value;

  get statusChoices(): { value: string; label: string; disabled?: boolean }[] {
    const e = this.employee;
    if (e.status === 'active') {
      return [
        { value: 'inactive', label: 'Inactivo (suspendido)' },
        { value: 'terminated', label: 'Dar de baja' },
      ];
    }
    if (e.status === 'inactive') {
      return [
        e.needs_setup
          ? { value: 'active', label: 'Activo · completa su perfil primero', disabled: true }
          : { value: 'active', label: 'Activo' },
        { value: 'terminated', label: 'Dar de baja' },
      ];
    }
    return [{ value: 'active', label: 'Reactivar (activo)' }];
  }

  async changeStatus(select: HTMLSelectElement): Promise<void> {
    const value = select.value;
    const e = this.employee;
    const today = new Date().toLocaleDateString('en-CA');
    const extra: Record<string, string> = {};

    // Baja y reingreso piden su fecha: definen hasta / desde cuándo se paga y se cuentan asistencias
    if (value === 'terminated' && e.status !== 'terminated') {
      const date = await this.dialog.prompt({
        title: `¿Dar de baja a ${e.first_name} ${e.last_name}?`,
        text: 'Se bloqueará su acceso a la app y al panel. Su historial se conserva. Hasta la fecha de baja se paga sueldo y se cuentan asistencias; después, nada.',
        inputType: 'date',
        inputLabel: 'Fecha de baja (último día que trabajó)',
        value: today,
        max: today,
        required: true,
        confirmText: 'Dar de baja',
        variant: 'danger',
      });
      if (!date) {
        select.value = '';
        return;
      }
      extra['terminated_on'] = date;
    } else if (value === 'active' && e.status === 'terminated') {
      const date = await this.dialog.prompt({
        title: `¿Reactivar a ${e.first_name} ${e.last_name}?`,
        text: 'Sus asistencias y faltas vuelven a contar desde la fecha de reingreso; el tiempo que estuvo fuera no cuenta como faltas.',
        inputType: 'date',
        inputLabel: 'Fecha de reingreso',
        value: today,
        max: today,
        required: true,
        confirmText: 'Reactivar',
      });
      if (!date) {
        select.value = '';
        return;
      }
      extra['rehired_on'] = date;
    }

    this.saveValue('status', 'Estatus', value, extra).subscribe({
      next: () => (this.isStatusOpen = false),
      // Cancelado o rechazado (sin lugar en el plan, perfil incompleto): el select vuelve a "Cambiar a…"
      error: () => (select.value = ''),
    });
  }

  saveField(field: string, label: string): (value: string) => Observable<unknown> {
    let save = this.saveFns.get(field);
    if (!save) {
      save = (value: string) => this.saveValue(field, label, value);
      this.saveFns.set(field, save);
    }
    return save;
  }

  private saveValue(field: string, label: string, value: string, extra: Record<string, unknown> = {}): Observable<unknown> {
    const employee = this.employee;
    const payload: Record<string, unknown> = { [field]: this.parse(field, value), ...extra };

    if (field === 'office_id') {
      // Al cambiar de oficina se asigna el primer turno de esa oficina
      const shift = this.catalogos.shifts.find((s) => s.office_id === Number(value));
      if (!shift) {
        this.toast.error('Esa oficina no tiene turnos. Crea uno en Turnos.');
        return throwError(() => new Error('sin turno'));
      }
      payload['shift_id'] = shift.id;
    }

    // La baja ya se confirmó con su fecha en changeStatus
    const confirmed: Promise<boolean> = Promise.resolve(true);

    return from(confirmed).pipe(
      switchMap((ok) => {
        if (!ok) {
          return throwError(() => new Error('cancelado'));
        }
        const done = this.dialog.processing();
        return this.empleadoService.update(employee.public_id, payload).pipe(
          finalize(done),
          tap(() => {
            this.toast.success(field === 'pin' ? 'El PIN anterior ya no funciona.' : `${label} actualizado.`, {
              title: 'Cambio guardado',
              duration: 2800,
            });
            this.updated.emit();
          }),
          catchError((e) => {
            this.toast.error(errorMessage(e), { title: `No se guardó ${label.toLowerCase()}` });
            return throwError(() => e);
          }),
        );
      }),
    );
  }

  private parse(field: string, value: string): unknown {
    if (['office_id', 'shift_id', 'area_id'].includes(field)) {
      return Number(value);
    }
    if (field === 'salary') {
      return value === '' ? null : Number(value);
    }
    return value === '' ? null : value;
  }

  uploadPhoto(file: File): void {
    this.uploadingPhoto = true;
    const done = this.dialog.processing();
    this.empleadoService.uploadPhoto(this.employee.public_id, file).subscribe({
      next: ({ photo_url }) => {
        done();
        this.uploadingPhoto = false;
        this.photoChanged.emit(photo_url);
        this.toast.success('Ya aparece en la ficha y en la credencial PDF.', {
          title: 'Foto actualizada',
          icon: 'person-badge',
        });
      },
      error: (e) => {
        done();
        this.uploadingPhoto = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo subir la foto' });
      },
    });
  }

  removePhoto(): void {
    this.uploadingPhoto = true;
    const done = this.dialog.processing();
    this.empleadoService.removePhoto(this.employee.public_id).subscribe({
      next: ({ photo_url }) => {
        done();
        this.uploadingPhoto = false;
        this.photoChanged.emit(photo_url);
        this.toast.info('La credencial volverá a mostrar sus iniciales.', { title: 'Foto eliminada', icon: 'person-x' });
      },
      error: (e) => {
        done();
        this.uploadingPhoto = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo quitar la foto' });
      },
    });
  }
}
