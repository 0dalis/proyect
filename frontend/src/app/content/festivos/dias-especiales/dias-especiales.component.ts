import { NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Office } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { CompanyDay, OrganizacionService } from '../../../services/organizacion.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';

/**
 * Días especiales: RH declara un día de home office para toda la empresa (o
 * algunas oficinas), p. ej. por una manifestación, o cita en oficina a los
 * empleados remotos. Ese día la app valida (o no) la geocerca en consecuencia.
 *   <app-dias-especiales></app-dias-especiales>
 */
@Component({
  selector: 'app-dias-especiales',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule],
  templateUrl: './dias-especiales.component.html',
})
export class DiasEspecialesComponent implements OnInit {
  days: CompanyDay[] = [];
  offices: Office[] = [];
  /** Oficinas marcadas; ninguna = toda la empresa. */
  selectedOffices = new Set<number>();
  form: FormGroup;
  busy = false;

  constructor(
    private fb: FormBuilder,
    private organizacion: OrganizacionService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.form = this.fb.group({
      date: ['', Validators.required],
      mode: ['remote' as CompanyDay['mode'], Validators.required],
      reason: ['', [Validators.required, Validators.maxLength(200)]],
    });
  }

  ngOnInit(): void {
    this.load();
    this.organizacion.offices().subscribe({ next: (offices) => (this.offices = offices) });
  }

  load(): void {
    this.organizacion.companyDays().subscribe({
      next: (days) => (this.days = days),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  toggleOffice(id: number): void {
    this.selectedOffices.has(id) ? this.selectedOffices.delete(id) : this.selectedOffices.add(id);
  }

  officeNames(ids: number[] | null): string {
    if (!ids?.length) return 'Toda la empresa';
    return this.offices.filter((o) => ids.includes(o.id)).map((o) => o.name).join(', ') || `${ids.length} oficinas`;
  }

  label(date: string): string {
    return new Date(`${date}T12:00:00`).toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy = true;
    this.organizacion.addCompanyDay({ ...this.form.value, office_ids: [...this.selectedOffices] }).subscribe({
      next: () => {
        this.busy = false;
        this.toast.success('Día especial guardado. La app ya lo toma en cuenta.');
        this.form.reset({ date: '', mode: 'remote', reason: '' });
        this.selectedOffices.clear();
        this.load();
      },
      error: (e) => {
        this.busy = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  async remove(day: CompanyDay): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: '¿Quitar este día especial?',
      text: `${this.label(day.date)}: ${day.reason}`,
      confirmText: 'Quitar',
      variant: 'danger',
    });
    if (!confirmed) return;
    this.organizacion.deleteCompanyDay(day.id).subscribe({
      next: () => this.load(),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
}
