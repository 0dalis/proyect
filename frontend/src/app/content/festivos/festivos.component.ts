import { NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Holiday } from '../../models';
import { DialogService } from '../../services/dialog.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

/**
 * Días festivos: no cuentan como falta y, si se trabajan, la pre-nómina paga
 * el día doble adicional (art. 75 LFT). Los oficiales se cargan con un botón.
 */
import { DiasEspecialesComponent } from './dias-especiales/dias-especiales.component';

@Component({
  selector: 'app-festivos',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, PageHeaderComponent, SkeletonComponent, DiasEspecialesComponent],
  templateUrl: './festivos.component.html',
  styleUrl: './festivos.component.css',
})
export class FestivosComponent implements OnInit {
  loading = true;
  busy = false;
  year = new Date().getFullYear();
  holidays: Holiday[] = [];
  holidayForm: FormGroup;

  constructor(
    private fb: FormBuilder,
    private organizacionService: OrganizacionService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.holidayForm = this.fb.group({
      date: ['', Validators.required],
      name: ['', [Validators.required, Validators.maxLength(120)]],
    });
  }

  ngOnInit(): void {
    this.loadHolidays();
  }

  loadHolidays(): void {
    this.loading = true;
    this.organizacionService.holidays(this.year).subscribe({
      next: (holidays) => {
        this.holidays = holidays;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  changeYear(delta: number): void {
    this.year += delta;
    this.loadHolidays();
  }

  loadOfficial(): void {
    const year = this.year;
    this.busy = true;
    const done = this.dialog.processing();
    this.organizacionService.loadOfficialHolidays(year).subscribe({
      next: ({ added, holidays }) => {
        done();
        this.busy = false;
        this.holidays = holidays;
        this.toast.success(added ? `Agregamos ${added} días de descanso obligatorio.` : 'Ya estaban todos los oficiales.', {
          title: `Festivos ${year}`,
          icon: 'calendar-check',
        });
      },
      error: (e) => {
        done();
        this.busy = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  saveHoliday(): void {
    const name = String(this.holidayForm.value.name ?? '').trim();
    if (this.holidayForm.invalid || !name) {
      this.holidayForm.markAllAsTouched();
      return;
    }
    this.busy = true;
    const done = this.dialog.processing();
    this.organizacionService.addHoliday(this.holidayForm.value.date, name).subscribe({
      next: () => {
        done();
        this.busy = false;
        this.toast.success(`${name} agregado.`);
        this.holidayForm.reset({ date: '', name: '' });
        this.loadHolidays();
      },
      error: (e) => {
        done();
        this.busy = false;
        this.toast.error(errorMessage(e), { title: 'No se agregó' });
        const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
        for (const [field, messages] of Object.entries(errors ?? {})) {
          this.holidayForm.get(field)?.setErrors({ server: messages[0] });
          this.holidayForm.get(field)?.markAsTouched();
        }
      },
    });
  }

  async deleteHoliday(holiday: Holiday): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Quitar ${holiday.name}?`,
      text: holiday.is_official
        ? 'Es un descanso obligatorio de la Ley Federal del Trabajo. Si lo quitas, contará como día laboral.'
        : 'Ese día volverá a contar como laboral.',
      confirmText: 'Quitar',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.organizacionService.deleteHoliday(holiday.id).subscribe({
      next: () => {
        done();
        this.holidays = this.holidays.filter((h) => h.id !== holiday.id);
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  /** "2026-09-16" → "miércoles 16 de septiembre" (sin desfase por zona horaria). */
  label(date: string): string {
    const [y, m, d] = date.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('es-MX', {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      timeZone: 'UTC',
    }).format(new Date(Date.UTC(y, m - 1, d)));
  }

  isFieldInvalid(field: string): boolean {
    const control = this.holidayForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.holidayForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    return 'Campo inválido';
  }
}
