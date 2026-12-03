import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormArray, FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Office, Shift } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { OrganizacionService } from '../../../services/organizacion.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { WEEKDAYS } from '../../../utils/labels';
import { ModalComponent } from '../../shippets/modal/modal.component';
import { PageHeaderComponent } from '../../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

interface SpecialDay {
  day: number;
  starts_at: string;
  ends_at: string;
  break_minutes: number;
}

/**
 * Rango de los deslizadores (el backend valida lo mismo). La falta siempre va
 * al menos 1 min después de la tolerancia, para que siempre exista el retardo:
 * tolerancia de 1 a 59 y falta de 2 a 60.
 */
const MIN_MINUTES = 1;
const MAX_MINUTES = 60;
const GAP = 1;
const DEFAULT_TOLERANCE = 15;
const DEFAULT_ABSENCE_AFTER = 60;
// Ventana para checar (el backend rechaza fuera de ella)
const DEFAULT_EARLY_CHECKIN = 120;
const DEFAULT_LATE_CHECKOUT = 240;
// Salir hasta N min antes del fin cuenta como a tiempo (el backend acepta de 5 a 20)
const DEFAULT_EARLY_LEAVE = 9;
/** Tramo de "Falta" que se dibuja después del límite en la barra de tiempo. */
const ABSENT_TAIL = 15;

const clampMinutes = (value: number, min = MIN_MINUTES, max = MAX_MINUTES): number =>
  Math.min(max, Math.max(min, Math.round(Number(value) || 0)));
const toMinutes = (time: string): number => {
  const [h, m] = String(time ?? '')
    .split(':')
    .map(Number);
  return (h || 0) * 60 + (m || 0);
};

/**
 * Cards de turnos y su modal (días activos, comida y horario especial por día).
 * El modal sigue el estilo iOS: secciones agrupadas, días como pastillas y
 * tolerancia / falta con deslizadores de 1 a 60 min y una barra que muestra
 * hasta qué hora es a tiempo, retardo o falta.
 */
@Component({
  selector: 'app-turnos',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    ReactiveFormsModule,
    RouterLink,
    ModalComponent,
    PageHeaderComponent,
    SkeletonComponent,
    HelpTipComponent,
  ],
  templateUrl: './turnos.component.html',
  styleUrl: './turnos.component.css',
})
export class TurnosComponent implements OnInit {
  loading = true;
  shifts: Shift[] = [];
  offices: Office[] = [];
  /** Sin oficinas no se puede crear un turno (cada turno pertenece a una). */
  officesLoaded = false;
  weekdays = WEEKDAYS;

  isShiftModalOpen = false;
  editingId: number | null = null;
  shiftForm: FormGroup;
  readonly minMinutes = MIN_MINUTES;
  readonly maxMinutes = MAX_MINUTES;
  /** Tolerancia: 1 a 59 · falta: 2 a 60 (siempre al menos 1 min de retardo). */
  readonly toleranceMax = MAX_MINUTES - GAP;
  readonly absenceMin = MIN_MINUTES + GAP;
  /** El turno guardado tenía tolerancia o falta fuera de 1-60 y se ajustó al abrirlo. */
  adjustedRange = false;

  constructor(
    private fb: FormBuilder,
    private organizacionService: OrganizacionService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.shiftForm = this.fb.group({
      office_id: [null as number | null, Validators.required],
      name: ['', [Validators.required, Validators.maxLength(120)]],
      starts_at: ['09:00', Validators.required],
      ends_at: ['18:00', Validators.required],
      break_minutes: [60, [Validators.required, Validators.min(0), Validators.max(240)]],
      weekdays: [[1, 2, 3, 4, 5] as number[]],
      special: this.fb.array([]),
      tolerance_minutes: [
        DEFAULT_TOLERANCE,
        [Validators.required, Validators.min(MIN_MINUTES), Validators.max(MAX_MINUTES - GAP)],
      ],
      absence_after_minutes: [
        DEFAULT_ABSENCE_AFTER,
        [Validators.required, Validators.min(MIN_MINUTES + GAP), Validators.max(MAX_MINUTES)],
      ],
      early_checkin_minutes: [
        DEFAULT_EARLY_CHECKIN,
        [Validators.required, Validators.min(0), Validators.max(240)],
      ],
      early_leave_tolerance_minutes: [
        DEFAULT_EARLY_LEAVE,
        [Validators.required, Validators.min(5), Validators.max(20)],
      ],
      late_checkout_minutes: [
        DEFAULT_LATE_CHECKOUT,
        [Validators.required, Validators.min(30), Validators.max(480)],
      ],
      requires_geofence: [false],
    });

    // Sin ubicación en la oficina no se puede pedir geocerca (el backend también lo rechaza)
    this.shiftForm.get('office_id')!.valueChanges.subscribe(() => this.syncGeofenceControl());

    // Ligados: la falta siempre queda al menos 1 min después de la tolerancia
    // (el backend lo exige). Al acercar uno al otro, el otro se mueve con él.
    this.shiftForm.get('tolerance_minutes')!.valueChanges.subscribe((tolerance) => {
      if (Number(this.shiftForm.value.absence_after_minutes) < Number(tolerance) + GAP) {
        this.shiftForm.patchValue(
          { absence_after_minutes: Number(tolerance) + GAP },
          { emitEvent: false },
        );
      }
    });
    this.shiftForm.get('absence_after_minutes')!.valueChanges.subscribe((absence) => {
      if (Number(this.shiftForm.value.tolerance_minutes) > Number(absence) - GAP) {
        this.shiftForm.patchValue(
          { tolerance_minutes: Number(absence) - GAP },
          { emitEvent: false },
        );
      }
    });
  }

  ngOnInit(): void {
    this.loadShifts();
    this.organizacionService.offices().subscribe({
      next: (offices) => {
        this.offices = offices;
        this.officesLoaded = true;
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  get special(): FormArray {
    return this.shiftForm.get('special') as FormArray;
  }

  get selectedDays(): number[] {
    return this.shiftForm.value.weekdays;
  }

  loadShifts(): void {
    this.organizacionService.shifts().subscribe({
      next: (shifts) => {
        this.shifts = shifts;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  openShiftModal(shift?: Shift): void {
    this.editingId = shift?.id ?? null;
    this.special.clear();
    Object.entries(shift?.day_schedules ?? {}).forEach(([day, schedule]) =>
      this.pushSpecial({
        day: Number(day),
        starts_at: schedule.starts_at,
        ends_at: schedule.ends_at,
        break_minutes: schedule.break_minutes ?? shift?.break_minutes ?? 60,
      }),
    );
    this.shiftForm.patchValue({
      office_id: shift?.office_id ?? this.offices[0]?.id ?? null,
      name: shift?.name ?? '',
      starts_at: shift?.starts_at.slice(0, 5) ?? '09:00',
      ends_at: shift?.ends_at.slice(0, 5) ?? '18:00',
      break_minutes: shift?.break_minutes ?? 60,
      weekdays: [...(shift?.weekdays ?? [1, 2, 3, 4, 5])],
      early_checkin_minutes: shift?.early_checkin_minutes ?? DEFAULT_EARLY_CHECKIN,
      late_checkout_minutes: shift?.late_checkout_minutes ?? DEFAULT_LATE_CHECKOUT,
      early_leave_tolerance_minutes: shift?.early_leave_tolerance_minutes ?? DEFAULT_EARLY_LEAVE,
      requires_geofence: shift?.requires_geofence ?? false,
    });
    this.syncGeofenceControl();

    // Turnos guardados antes de los deslizadores pueden tener 0 o más de 60: se ajustan y se avisa
    const tolerance = shift?.tolerance_minutes ?? DEFAULT_TOLERANCE;
    const absence = shift?.absence_after_minutes ?? DEFAULT_ABSENCE_AFTER;
    const fixedTolerance = clampMinutes(tolerance, MIN_MINUTES, MAX_MINUTES - GAP);
    const fixedAbsence = Math.max(
      clampMinutes(absence, MIN_MINUTES + GAP, MAX_MINUTES),
      fixedTolerance + GAP,
    );
    this.adjustedRange = !!shift && (fixedTolerance !== tolerance || fixedAbsence !== absence);
    this.shiftForm.patchValue(
      { tolerance_minutes: fixedTolerance, absence_after_minutes: fixedAbsence },
      { emitEvent: false },
    );

    this.shiftForm.markAsUntouched();
    this.isShiftModalOpen = true;
  }

  // ---------- Ayudas visuales del modal ----------

  /** ¿Sale al día siguiente? */
  get isOvernight(): boolean {
    const { starts_at, ends_at } = this.shiftForm.value;
    return !!ends_at && ends_at <= starts_at;
  }

  /** "9 h de jornada · 8 h sin comida" (cruza la medianoche si es nocturno). */
  get workSummary(): string {
    const { starts_at, ends_at, break_minutes } = this.shiftForm.value;
    if (!starts_at || !ends_at || starts_at === ends_at) return '';
    const total = (toMinutes(ends_at) - toMinutes(starts_at) + 24 * 60) % (24 * 60);
    const worked = Math.max(0, total - Number(break_minutes || 0));
    const hours = (minutes: number) => {
      const h = Math.floor(minutes / 60);
      const m = minutes % 60;
      return m ? `${h} h ${m} min` : `${h} h`;
    };
    return Number(break_minutes) > 0
      ? `${hours(total)} de jornada · ${hours(worked)} sin comida`
      : `${hours(total)} de jornada`;
  }

  /** Parte recorrida de un deslizador (min a max), para el relleno de color (--fill). */
  fill(value: number, min: number, max: number): string {
    return `${((Number(value) - min) / (max - min)) * 100}%`;
  }

  /** Anchos (%) de la barra: a tiempo, retardo y un tramo fijo de falta. */
  get timeline(): { onTime: number; late: number; absent: number } {
    const tolerance = Number(this.shiftForm.value.tolerance_minutes) || 0;
    const absence = Math.max(tolerance, Number(this.shiftForm.value.absence_after_minutes) || 0);
    const total = absence + ABSENT_TAIL;
    return {
      onTime: (tolerance / total) * 100,
      late: ((absence - tolerance) / total) * 100,
      absent: (ABSENT_TAIL / total) * 100,
    };
  }

  /** Hora de entrada + minutos, p. ej. clockAt(15) con entrada 9:00 → "9:15". */
  clockAt(minutes: number): string {
    const total = (toMinutes(this.shiftForm.value.starts_at) + Number(minutes)) % (24 * 60);
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
  }

  /** Hora de entrada o salida ± minutos, p. ej. offsetClock('starts_at', -120) con entrada 9:00 → "7:00". */
  offsetClock(field: 'starts_at' | 'ends_at', minutes: number): string {
    const day = 24 * 60;
    const total = (((toMinutes(this.shiftForm.value[field]) + Number(minutes)) % day) + day) % day;
    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
  }

  /** 150 → "2 h 30 min" */
  duration(minutes: number): string {
    const h = Math.floor(Number(minutes) / 60);
    const m = Number(minutes) % 60;
    return [h ? `${h} h` : '', m ? `${m} min` : ''].filter(Boolean).join(' ') || '0 min';
  }

  closeShiftModal(): void {
    this.isShiftModalOpen = false;
  }

  setDays(days: number[]): void {
    this.shiftForm.patchValue({ weekdays: days });
    this.dropInactiveSpecials();
  }

  toggleDay(day: number): void {
    const days = this.selectedDays;
    this.setDays(days.includes(day) ? days.filter((d) => d !== day) : [...days, day]);
  }

  /** Días activos que aún no tienen horario especial (más el de la fila actual). */
  availableSpecialDays(currentDay?: number): { value: number; label: string }[] {
    const taken = (this.special.value as SpecialDay[]).map((s) => Number(s.day));
    return this.weekdays.filter(
      (d) =>
        this.selectedDays.includes(d.value) && (d.value === currentDay || !taken.includes(d.value)),
    );
  }

  addSpecialDay(): void {
    const [first] = this.availableSpecialDays();
    if (!first) {
      return;
    }
    // Propuesta típica: salir una hora antes
    const { starts_at, ends_at, break_minutes } = this.shiftForm.value;
    const [h, m] = String(ends_at).split(':').map(Number);
    const earlier = `${String((h + 23) % 24).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    this.pushSpecial({ day: first.value, starts_at, ends_at: earlier, break_minutes });
  }

  removeSpecialDay(index: number): void {
    this.special.removeAt(index);
  }

  /** "V 09:00–17:00" para la card del turno. */
  specialLabels(shift: Shift): string[] {
    return Object.entries(shift.day_schedules ?? {}).map(([day, s]) => {
      const short = this.weekdays.find((d) => d.value === Number(day))?.short ?? day;
      return `${short} ${s.starts_at}–${s.ends_at}`;
    });
  }

  get officeHasLocation(): boolean {
    const office = this.offices.find((o) => o.id === this.shiftForm.value.office_id);
    return office?.latitude != null && office?.longitude != null;
  }

  private syncGeofenceControl(): void {
    const control = this.shiftForm.get('requires_geofence')!;
    if (this.officeHasLocation) {
      control.enable({ emitEvent: false });
    } else {
      control.setValue(false, { emitEvent: false });
      control.disable({ emitEvent: false });
    }
  }

  saveShift(): void {
    if (this.shiftForm.invalid) {
      this.shiftForm.markAllAsTouched();
      return;
    }
    // getRawValue: incluye requires_geofence aunque esté desactivado (oficina sin ubicación = false)
    const { special, ...rest } = this.shiftForm.getRawValue();
    const payload = {
      ...rest,
      id: this.editingId ?? undefined,
      day_schedules: Object.fromEntries(
        (special as SpecialDay[]).map((s) => [
          String(s.day),
          { starts_at: s.starts_at, ends_at: s.ends_at, break_minutes: Number(s.break_minutes) },
        ]),
      ),
    };
    const done = this.dialog.processing();
    this.organizacionService.saveShift(payload).subscribe({
      next: () => {
        done();
        this.isShiftModalOpen = false;
        this.toast.success(`${rest.name} · ${rest.starts_at}–${rest.ends_at}`, {
          title: this.editingId ? 'Turno actualizado' : 'Turno creado',
          icon: 'calendar-check',
        });
        this.loadShifts();
      },
      error: (e) => {
        done();
        this.showServerErrors(e);
      },
    });
  }

  /** El backend rechaza si tiene empleados o es el único turno de su oficina. */
  async deleteShift(shift: Shift): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Eliminar "${shift.name}"?`,
      text: 'Solo se puede eliminar si no tiene empleados y su oficina tiene otro turno.',
      confirmText: 'Eliminar turno',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.organizacionService.deleteShift(shift.id).subscribe({
      next: () => {
        done();
        this.toast.success(shift.name, { title: 'Turno eliminado', icon: 'trash3' });
        this.loadShifts();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.shiftForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.shiftForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength'))
      return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('min')) return `El valor mínimo es ${control.errors['min'].min}`;
    if (control.hasError('max')) return `El valor máximo es ${control.errors['max'].max}`;
    return 'Campo inválido';
  }

  private pushSpecial(day: SpecialDay): void {
    this.special.push(
      this.fb.group({
        day: [day.day, Validators.required],
        starts_at: [day.starts_at, Validators.required],
        ends_at: [day.ends_at, Validators.required],
        break_minutes: [day.break_minutes, [Validators.min(0), Validators.max(240)]],
      }),
    );
  }

  /** Un día que ya no trabaja no puede tener horario especial. */
  private dropInactiveSpecials(): void {
    for (let i = this.special.length - 1; i >= 0; i--) {
      if (!this.selectedDays.includes(Number(this.special.at(i).value.day))) {
        this.special.removeAt(i);
      }
    }
  }

  private showServerErrors(e: unknown): void {
    this.toast.error(errorMessage(e));
    const errors =
      e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [field, messages] of Object.entries(errors ?? {})) {
      const control = this.shiftForm.get(field);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
