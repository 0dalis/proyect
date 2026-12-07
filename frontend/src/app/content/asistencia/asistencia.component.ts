import { DatePipe, NgFor, NgIf, NgClass } from '@angular/common';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectorRef, Component, OnInit } from '@angular/core';
import { fetchAllPages, periodText, printAs } from '../../utils/print';
import { FormBuilder, FormGroup, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { AttendanceRecord, Employee } from '../../models';
import { AsistenciaService } from '../../services/asistencia.service';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService } from '../../services/empleado.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { CHANNEL_LABELS, STATUS_LABELS } from '../../utils/labels';
import { TzDatePipe } from '../../utils/tz-date.pipe';
import { GeofenceMapComponent } from '../shippets/geofence-map/geofence-map.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';

/** Fecha de hoy menos `days` en formato YYYY-MM-DD (hora local). */
function isoDaysAgo(days: number): string {
  return new Date(Date.now() - days * 86_400_000).toLocaleDateString('en-CA');
}

/** Checadas de app, kiosko y registros manuales, con su ubicación. */
import { SearchOption, SearchSelectComponent } from '../shippets/search-select/search-select.component';
@Component({
  selector: 'app-asistencia',
  standalone: true,
  imports: [
    HelpTipComponent,
    NgIf,
    NgClass,
    NgFor,
    DatePipe,
    FormsModule,
    ReactiveFormsModule,
    TzDatePipe,
    GeofenceMapComponent,
    ModalComponent,
    PageHeaderComponent,
    SkeletonComponent,
    PaginatorComponent,
    SearchSelectComponent
  ],
  templateUrl: './asistencia.component.html',
  styleUrl: './asistencia.component.css',
})
export class AsistenciaComponent implements OnInit {
  labels = STATUS_LABELS;
  channels = CHANNEL_LABELS;
  canManage = false;
  myEmployeeId: number | null = null;

  loading = true;
  records: AttendanceRecord[] = [];
  page = 1;
  lastPage = 1;
  total = 0;
  perPage = PAGE_SIZES[0];
  employees: Employee[] = [];

  /** Opciones del select con búsqueda (nombre + código). */
  get employeeOptions(): SearchOption[] {
    return this.employees.map((e) => ({ value: e.id, label: `${e.first_name} ${e.last_name}`, hint: e.employee_code }));
  }
  /** Checada abierta en el mapa. */
  selected: AttendanceRecord | null = null;

  /** Resultado de la validación de zona (no hay coordenadas del empleado: no se guardan). */
  zone(record: AttendanceRecord): { label: string; css: string } {
    const distance = record.distance_meters;
    const radius = record.office?.geofence_radius ?? 0;
    if (record.channel === 'manual') return { label: 'Registro manual de RH', css: 'text-neutral-500' };
    if (record.channel.includes('kiosk')) return { label: 'Kiosko de la oficina', css: 'text-neutral-500' };
    if (record.geofence_skipped) return { label: 'Home office · sin validar zona', css: 'text-sky-700 dark:text-sky-400' };
    if (distance === null) return { label: 'Sin validación de zona', css: 'text-neutral-500' };
    return distance <= radius
      ? { label: `Dentro de la zona · a ${Math.round(distance)} m`, css: 'text-green-700 dark:text-green-400' }
      : { label: `Fuera de la zona · a ${Math.round(distance)} m`, css: 'text-amber-700 dark:text-amber-400' };
  }

  from = isoDaysAgo(6);
  to = isoDaysAgo(0);
  status = '';
  onlyMine = false;

  isManualModalOpen = false;
  manualForm: FormGroup;

  constructor(
    private fb: FormBuilder,
    public auth: AuthService,
    private asistenciaService: AsistenciaService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
    private cdr: ChangeDetectorRef,
  ) {
    this.manualForm = this.fb.group({
      employee_id: [null, Validators.required],
      recorded_at: ['', Validators.required],
      reason: [''],
    });
  }

  ngOnInit(): void {
    this.canManage = this.auth.can('attendance.manage');
    this.myEmployeeId = this.auth.user?.employee?.id ?? null;
    this.loadRecords();
  }

  /** Filas para imprimir: todas las páginas del filtro (se piden al tocar "Descargar PDF"). */
  printRows: AttendanceRecord[] = [];
  printing = false;
  printedAt = new Date();

  /** PDF con todo el filtro: el navegador lo arma con "Guardar como PDF", no el servidor. */
  async downloadPdf(): Promise<void> {
    this.printing = true;
    try {
      this.printRows = await fetchAllPages((page, per_page) => this.asistenciaService.list({ ...this.listFilters, page, per_page }));
      this.printedAt = new Date();
      this.cdr.detectChanges(); // la tabla ya en el DOM antes de abrir el diálogo
      printAs(`Asistencia ${this.from} a ${this.to}`);
    } catch (e) {
      this.toast.error(e instanceof Error && !(e instanceof HttpErrorResponse) ? e.message : errorMessage(e));
    } finally {
      this.printing = false;
    }
  }

  get periodText(): string {
    return periodText({ from: this.from, to: this.to });
  }

  private get listFilters() {
    return { from: this.from, to: this.to, status: this.status, employee_id: this.onlyMine ? this.myEmployeeId : null };
  }

  /** Sin página = vuelve a la 1 (al cambiar filtros o registrar una checada). */
  loadRecords(page = 1): void {
    this.loading = true;
    this.asistenciaService
      .list({ ...this.listFilters, page, per_page: this.perPage })
      .subscribe({
        next: (result) => {
          this.records = result.data;
          this.page = result.current_page;
          this.lastPage = result.last_page;
          this.total = result.total;
          this.loading = false;
        },
        error: (e) => {
          this.loading = false;
          this.toast.error(errorMessage(e));
        },
      });
  }

  openManualModal(): void {
    if (this.employees.length) {
      this.showManualModal();
      return;
    }
    const done = this.dialog.processing();
    this.empleadoService.active().subscribe({
      next: (employees) => {
        done();
        this.employees = employees;
        this.showManualModal();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  private showManualModal(): void {
    // Hora local (no UTC): Laravel la interpreta en la zona de la oficina del empleado
    const now = new Date();
    const local = new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
    this.manualForm.reset({ employee_id: this.employees[0]?.id ?? null, recorded_at: local, reason: '' });
    // Motivo obligatorio para RH; el dueño puede omitirlo
    this.manualForm.get('reason')!.setValidators(this.auth.isOwner() ? [] : [Validators.required]);
    this.manualForm.get('reason')!.updateValueAndValidity();
    this.isManualModalOpen = true;
  }

  closeManualModal(): void {
    this.isManualModalOpen = false;
  }

  isFieldInvalid(field: string): boolean {
    const control = this.manualForm.get(field);
    return !!(control?.invalid && control.touched);
  }

  getErrorMessage(field: string): string {
    return this.manualForm.get(field)?.hasError('required') ? 'Este campo es obligatorio.' : '';
  }

  saveManual(): void {
    if (this.manualForm.invalid) {
      this.manualForm.markAllAsTouched();
      return;
    }
    const { employee_id, recorded_at, reason } = this.manualForm.value;
    const done = this.dialog.processing();
    this.asistenciaService.registerManual(Number(employee_id), String(recorded_at).replace('T', ' '), reason).subscribe({
      next: (result) => {
        done();
        this.closeManualModal();
        this.toast.success(`${result.type_label} · ${result.status_label}.`, {
          title: 'Registro manual guardado',
          icon: 'clock-history',
        });
        this.loadRecords();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  async toggleJustified(record: AttendanceRecord): Promise<void> {
    const reason = await this.dialog.prompt({
      title: record.is_justified ? 'Quitar justificación' : 'Justificar',
      inputLabel: this.auth.isOwner() ? 'Motivo (opcional)' : 'Motivo',
      required: !this.auth.isOwner(),
    });
    if (reason === null) return;
    const done = this.dialog.processing();
    this.asistenciaService.setJustified(record.id, !record.is_justified, reason).subscribe({
      next: () => {
        done();
        this.toast.success(
          record.is_justified ? 'La checada vuelve a contar para bonos.' : 'Esta checada ya no cuenta contra bonos.',
          { title: record.is_justified ? 'Justificación quitada' : 'Checada justificada' },
        );
        record.is_justified = !record.is_justified;
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  /** 485 → "8 h 05 min" */
  hours(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return m ? `${h} h ${String(m).padStart(2, '0')} min` : `${h} h`;
  }
}
