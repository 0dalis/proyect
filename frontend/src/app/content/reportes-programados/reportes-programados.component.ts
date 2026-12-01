import { NgClass, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormArray, FormBuilder, FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ScheduledReport, ScheduledReportOptions, ScheduledReportPayload } from '../../models';
import { DialogService } from '../../services/dialog.service';
import { ReporteService } from '../../services/reporte.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

const WEEKDAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
const MAX_RECIPIENTS = 3;

/**
 * Reportes de asistencia que se envían solos por correo (Plus y Premium, dueño
 * o administradores con permiso de reportes). Hasta 4 por empresa; el periodo
 * siempre termina el día anterior al envío.
 */
@Component({
  selector: 'app-reportes-programados',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, ReactiveFormsModule, RouterLink, ModalComponent, PageHeaderComponent, SkeletonComponent],
  templateUrl: './reportes-programados.component.html',
})
export class ReportesProgramadosComponent implements OnInit {
  loading = true;
  reports: ScheduledReport[] = [];
  max = 4;
  options: ScheduledReportOptions | null = null;

  weekdays = WEEKDAYS.map((label, i) => ({ value: i + 1, label }));
  monthDays = [...Array.from({ length: 28 }, (_, i) => ({ value: i + 1, label: `Día ${i + 1}` })), { value: 0, label: 'Último día' }];
  times = Array.from({ length: 48 }, (_, i) => `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`);

  isModalOpen = false;
  editing: ScheduledReport | null = null;
  saving = false;
  employeeSearch = '';
  form: FormGroup;

  /** "Enviar ahora": fecha de corte. */
  sendTarget: ScheduledReport | null = null;
  sendCutoff = new FormControl('', { nonNullable: true, validators: Validators.required });
  sending = false;

  constructor(
    private fb: FormBuilder,
    private reportes: ReporteService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.form = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(80)]],
      frequency: ['biweekly'],
      weekday: [1],
      day1: [13],
      day2: [27],
      send_time: ['09:00'],
      employees_scope: ['all'],
      area_ids: [[] as number[]],
      employee_ids: [[] as number[]],
      format: ['pdf'],
      detail: ['summary'],
      recipients: this.fb.array([this.emailControl()]),
      include_payroll: [false],
      payroll_acknowledged: [false],
      include_bonuses: [false],
    });
  }

  get recipients(): FormArray<FormControl<string>> {
    return this.form.get('recipients') as FormArray<FormControl<string>>;
  }

  get value() {
    return this.form.getRawValue();
  }

  get filteredEmployees() {
    const term = this.employeeSearch.trim().toLowerCase();
    const all = this.options?.employees ?? [];
    return term ? all.filter((e) => `${e.name} ${e.code}`.toLowerCase().includes(term)) : all;
  }

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.reportes.scheduled().subscribe({
      next: (list) => {
        this.reports = list.data;
        this.max = list.max;
        this.options = list.options;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  // --- Tabla ---

  scopeLabel(report: ScheduledReport): string {
    if (report.employees_scope === 'areas') {
      const names = (report.area_ids ?? []).map((id) => this.options?.areas.find((a) => a.id === id)?.name).filter(Boolean);
      return names.length ? names.join(', ') : 'Áreas';
    }
    if (report.employees_scope === 'employees') {
      const count = report.employee_ids?.length ?? 0;
      return `${count} ${count === 1 ? 'empleado' : 'empleados'}`;
    }
    return 'Todos';
  }

  periodLabel(report: ScheduledReport): string {
    return { weekly: 'Últimos 7 días', biweekly: 'Quincena en curso', monthly: 'Mes en curso' }[report.frequency];
  }

  /** Fecha y hora en la zona de la empresa. */
  when(value: string | null): string {
    if (!value) {
      return '—';
    }
    return new Intl.DateTimeFormat('es-MX', {
      dateStyle: 'medium',
      timeStyle: 'short',
      timeZone: this.options?.timezone ?? 'America/Mexico_City',
    }).format(new Date(value));
  }

  // --- Crear / editar ---

  openModal(report?: ScheduledReport): void {
    this.editing = report ?? null;
    this.employeeSearch = '';
    const days = report?.month_days ?? [13, 27];
    this.recipients.clear();
    (report?.recipients ?? ['']).forEach((email) => this.recipients.push(this.emailControl(email)));
    this.form.reset({
      name: report?.name ?? '',
      frequency: report?.frequency ?? 'biweekly',
      weekday: report?.weekday ?? 1,
      day1: days[0] ?? 13,
      day2: days[1] ?? 27,
      send_time: report?.send_time ?? '09:00',
      employees_scope: report?.employees_scope ?? 'all',
      area_ids: report?.area_ids ?? [],
      employee_ids: report?.employee_ids ?? [],
      format: report?.format ?? 'pdf',
      detail: report?.detail ?? 'summary',
      include_payroll: report?.include_payroll ?? false,
      payroll_acknowledged: report?.payroll_acknowledged ?? false,
      include_bonuses: report?.include_bonuses ?? false,
    });
    this.isModalOpen = true;
  }

  closeModal(): void {
    this.isModalOpen = false;
  }

  addRecipient(): void {
    if (this.recipients.length < MAX_RECIPIENTS) {
      this.recipients.push(this.emailControl());
    }
  }

  removeRecipient(index: number): void {
    if (this.recipients.length > 1) {
      this.recipients.removeAt(index);
    }
  }

  canAddRecipient(): boolean {
    return this.recipients.length < MAX_RECIPIENTS;
  }

  toggleId(field: 'area_ids' | 'employee_ids', id: number, checked: boolean): void {
    const current: number[] = this.form.value[field] ?? [];
    this.form.patchValue({ [field]: checked ? [...current, id] : current.filter((x) => x !== id) });
  }

  isChecked(field: 'area_ids' | 'employee_ids', id: number): boolean {
    return (this.form.value[field] ?? []).includes(id);
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const v = this.value;
    if (v.include_payroll && !v.payroll_acknowledged) {
      this.toast.error('Marca la casilla para confirmar que la pre-nómina es solo una guía.');
      return;
    }

    const payload: ScheduledReportPayload & { payroll_acknowledged: boolean } = {
      name: v.name,
      frequency: v.frequency,
      weekday: v.frequency === 'weekly' ? v.weekday : null,
      month_days: v.frequency === 'biweekly' ? [v.day1, v.day2] : v.frequency === 'monthly' ? [v.day1] : null,
      send_time: v.send_time,
      employees_scope: v.employees_scope,
      area_ids: v.employees_scope === 'areas' ? v.area_ids : null,
      employee_ids: v.employees_scope === 'employees' ? v.employee_ids : null,
      format: v.format,
      detail: v.detail,
      recipients: (v.recipients as string[]).map((email) => email.trim()).filter(Boolean),
      include_payroll: !!this.options?.can_payroll && v.include_payroll,
      payroll_acknowledged: v.payroll_acknowledged,
      include_bonuses: !!this.options?.can_bonuses && v.include_bonuses,
    };

    this.saving = true;
    this.reportes.saveScheduled(payload, this.editing?.id).subscribe({
      next: () => {
        this.saving = false;
        this.isModalOpen = false;
        this.toast.success(this.editing ? 'Reporte actualizado.' : 'Reporte programado.');
        this.load();
      },
      error: (e) => {
        this.saving = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo guardar' });
      },
    });
  }

  // --- Acciones ---

  async remove(report: ScheduledReport): Promise<void> {
    const ok = await this.dialog.confirm({
      title: `¿Eliminar «${report.name}»?`,
      text: 'Ya no se enviará. El historial de envíos se queda en la bitácora.',
      confirmText: 'Eliminar',
      variant: 'danger',
    });
    if (!ok) {
      return;
    }
    this.reportes.deleteScheduled(report.id).subscribe({
      next: () => {
        this.toast.success('Reporte eliminado.');
        this.load();
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  toggle(report: ScheduledReport): void {
    this.reportes.toggleScheduled(report.id).subscribe({
      next: (updated) => {
        this.replace(updated);
        this.toast.success(updated.is_active ? 'Reporte reanudado.' : 'Reporte pausado.');
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  sendTest(report: ScheduledReport): void {
    this.reportes.testScheduled(report.id).subscribe({
      next: (response) => this.toast.success(response.message, { title: 'Prueba en camino' }),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  openSend(report: ScheduledReport): void {
    this.sendTarget = report;
    this.sendCutoff.setValue(this.yesterday());
  }

  async confirmSend(): Promise<void> {
    const report = this.sendTarget;
    if (!report || this.sendCutoff.invalid) {
      return;
    }

    // Si ya hay un envío automático programado, se pregunta si se omite
    let skipNext = false;
    if (report.is_active && report.next_run_at) {
      skipNext = await this.dialog.confirm({
        title: '¿Omitir el próximo envío automático?',
        text: `El siguiente envío automático es el ${this.when(report.next_run_at)}; si lo omites, ese día no se enviará.`,
        confirmText: 'Sí, omitirlo',
        cancelText: 'No, enviar ambos',
        variant: 'warning',
      });
    }

    this.sending = true;
    this.reportes.sendScheduled(report.id, this.sendCutoff.value, skipNext).subscribe({
      next: (response) => {
        this.sending = false;
        this.sendTarget = null;
        this.replace(response.report);
        this.toast.success(response.message);
      },
      error: (e) => {
        this.sending = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo enviar' });
      },
    });
  }

  private replace(report: ScheduledReport): void {
    this.reports = this.reports.map((r) => (r.id === report.id ? report : r));
  }

  /** Ayer en la zona horaria de la empresa, como yyyy-mm-dd. */
  yesterday(): string {
    const tz = this.options?.timezone ?? 'America/Mexico_City';
    const date = new Date(Date.now() - 24 * 60 * 60 * 1000);
    return new Intl.DateTimeFormat('en-CA', { timeZone: tz }).format(date);
  }

  today(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: this.options?.timezone ?? 'America/Mexico_City' }).format(new Date());
  }

  private emailControl(value = ''): FormControl<string> {
    return new FormControl(value, { nonNullable: true, validators: [Validators.required, Validators.email] });
  }
}
