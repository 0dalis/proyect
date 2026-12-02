import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { FormBuilder, FormGroup, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { EmployeeDetail } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { WEEKDAYS } from '../../../utils/labels';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';

/**
 * Periodos de home office por días de la semana: esos días no se valida la geocerca.
 *   <app-detalle-home-office [employee]="e" [canEdit]="..." (updated)="..."></app-detalle-home-office>
 */
@Component({
  selector: 'app-detalle-home-office',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, FormsModule, ReactiveFormsModule, HelpTipComponent],
  templateUrl: './home-office.component.html',
})
export class DetalleHomeOfficeComponent implements OnChanges {
  @Input() employee!: EmployeeDetail;
  @Input() canEdit = false;
  @Output() updated = new EventEmitter<void>();

  weekdays = WEEKDAYS;
  remoteForm: FormGroup;
  /** Días marcados; sin ninguno = todos los días del rango. */
  days = new Set<number>();
  /** El formulario de periodo va plegado para no saturar la tarjeta */
  isFormOpen = false;

  get selectedDays(): number[] {
    return [...this.days];
  }

  cancelForm(): void {
    this.isFormOpen = false;
    this.remoteForm.reset({ starts_on: '', ends_on: '' });
    this.days = new Set();
  }

  constructor(
    private fb: FormBuilder,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.remoteForm = this.fb.group({
      starts_on: ['', Validators.required],
      ends_on: [''],
    });
  }

  /** Cupo mensual en edición; se precarga del empleado. */
  quota = 0;

  ngOnChanges(): void {
    this.quota = this.employee?.home_office_days_per_month ?? 0;
  }

  saveQuota(): void {
    const done = this.dialog.processing();
    this.empleadoService.update(this.employee.public_id, { home_office_days_per_month: Number(this.quota) }).subscribe({
      next: () => {
        done();
        this.toast.success('Cupo de home office guardado.');
        this.updated.emit();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  toggleDay(day: number): void {
    this.days.has(day) ? this.days.delete(day) : this.days.add(day);
  }

  weekdayNames(days: number[] | null): string {
    return days?.length
      ? WEEKDAYS.filter((d) => days.includes(d.value))
          .map((d) => d.label.slice(0, 3))
          .join(', ')
      : 'Todos los días';
  }

  saveRemote(): void {
    if (this.remoteForm.invalid) {
      return;
    }
    const { starts_on, ends_on } = this.remoteForm.value;
    const done = this.dialog.processing();
    this.empleadoService
      .addRemotePeriod(this.employee.public_id, {
        starts_on,
        ends_on: ends_on || null,
        weekdays: this.days.size ? [...this.days].sort() : null,
      })
      .subscribe({
        next: () => {
          done();
          this.toast.success('Esos días no se validará la geocerca.', {
            title: 'Home office agregado',
            icon: 'house-door-fill',
          });
          this.cancelForm();
          this.updated.emit();
        },
        error: (e) => {
          done();
          this.toast.error(errorMessage(e));
        },
      });
  }

  async deleteRemote(periodId: number): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: '¿Quitar este periodo de home office?',
      text: 'Esos días volverá a validarse la geocerca.',
      confirmText: 'Quitar',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.empleadoService.deleteRemotePeriod(this.employee.public_id, periodId).subscribe({
      next: () => {
        done();
        this.toast.success('Periodo eliminado.', { icon: 'trash3' });
        this.updated.emit();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}
