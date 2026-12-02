import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnInit, Output } from '@angular/core';
import { EmployeeDay, EmployeeStats, StatsPeriod } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { StatusChartComponent, StatusPoint } from '../../shippets/status-chart/status-chart.component';
import { PAGE_SIZES, PaginatorComponent } from '../../shippets/paginator/paginator.component';

export const DAY_LABELS: Record<string, string> = {
  on_time: 'A tiempo',
  late: 'Retardo',
  absent: 'Falta',
  excused: 'Vacaciones / permiso',
  rest: 'Descanso',
  holiday: 'Festivo',
  pending: 'Pendiente',
  not_employed: '—',
};

/**
 * Asistencia por semana, mes o año: indicadores (gráfica solo en el año) o tabla de días, según `view`.
 * "Reporte PDF" avisa al padre, que agrega la foto del calendario.
 *   <app-detalle-estadisticas [key]="e.public_id" [firstName]="e.first_name" (report)="downloadReport($event)">
 */
@Component({
  selector: 'app-detalle-estadisticas',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, StatusChartComponent, PaginatorComponent],
  templateUrl: './estadisticas.component.html',
})
export class DetalleEstadisticasComponent implements OnInit {
  @Input() key = '';
  @Input() firstName = '';
  /** 'resumen' = indicadores (+ gráfica en el año); 'dias' = tabla de días */
  @Input() view: 'resumen' | 'dias' = 'resumen';
  @Output() report = new EventEmitter<{ period: StatsPeriod; date: string; label: string }>();

  dayLabels = DAY_LABELS;
  periodOptions: { value: StatsPeriod; label: string }[] = [
    { value: 'week', label: 'Semana' },
    { value: 'month', label: 'Mes' },
    { value: 'year', label: 'Año' },
  ];

  period: StatsPeriod = 'month';
  anchor = new Date();
  loading = true;
  stats: EmployeeStats | null = null;
  chartPoints: StatusPoint[] = [];
  visibleDays: EmployeeDay[] = [];
  /** Filtro y página de la tabla de días ('' = todos) */
  statusFilter = '';
  dayPage = 1;
  dayPerPage = PAGE_SIZES[0];
  dayFilters = [
    { value: '', label: 'Todos' },
    { value: 'late', label: 'Retardos' },
    { value: 'absent', label: 'Faltas' },
    { value: 'on_time', label: 'A tiempo' },
    { value: 'excused', label: 'Vacaciones / permiso' },
  ];
  rangeLabel = '';

  constructor(
    private empleadoService: EmpleadoService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.loadStats();
  }

  loadStats(): void {
    this.loading = true;
    this.empleadoService.stats(this.key, this.period, this.anchorIso()).subscribe({
      next: (stats) => {
        this.stats = stats;
        this.chartPoints = stats.buckets.map((b) => ({
          label: b.label,
          on_time: b.on_time,
          late: b.late,
          absent: b.absent,
          excused: b.excused,
        }));
        // Sin días por venir: la tabla empieza en el último día que ya pasó
        const today = new Date().toLocaleDateString('en-CA');
        this.visibleDays = stats.days.filter((d) => d.status !== 'not_employed' && d.date <= today).reverse();
        this.dayPage = 1;
        this.rangeLabel = this.labelFor(stats);
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  setPeriod(period: StatsPeriod): void {
    this.period = period;
    this.anchor = new Date();
    this.loadStats();
  }

  move(step: number): void {
    const next = new Date(this.anchor);
    if (this.period === 'week') {
      next.setDate(next.getDate() + step * 7);
    } else if (this.period === 'month') {
      next.setMonth(next.getMonth() + step, 1);
    } else {
      next.setFullYear(next.getFullYear() + step);
    }
    this.anchor = next;
    this.loadStats();
  }

  downloadReport(): void {
    this.report.emit({ period: this.period, date: this.anchorIso(), label: this.rangeLabel });
  }

  get filteredDays(): EmployeeDay[] {
    return this.statusFilter ? this.visibleDays.filter((d) => d.status === this.statusFilter) : this.visibleDays;
  }

  get pagedDays(): EmployeeDay[] {
    return this.filteredDays.slice((this.dayPage - 1) * this.dayPerPage, this.dayPage * this.dayPerPage);
  }

  get dayLastPage(): number {
    return Math.max(1, Math.ceil(this.filteredDays.length / this.dayPerPage));
  }

  setStatusFilter(value: string): void {
    this.statusFilter = value;
    this.dayPage = 1;
  }

  /** Hoy sin entrada y ya pasó su hora: el calendario lo pinta como retardo, la tarjeta también lo cuenta. */
  get overdueCount(): number {
    return this.stats?.days.filter((d) => d.overdue).length ?? 0;
  }

  /** Días a tiempo cuya checada capturó RH (en el calendario van en cian). */
  get manualOnTimeCount(): number {
    return this.stats?.days.filter((d) => d.status === 'on_time' && this.isManual(d)).length ?? 0;
  }

  /** Alguna checada del día la capturó RH a mano. */
  isManual(day: EmployeeDay): boolean {
    return day.records?.some((r) => r.channel === 'manual') ?? false;
  }

  /** Días sin jornada (descanso, por venir, festivo) se ven atenuados. */
  isQuiet(day: EmployeeDay): boolean {
    return day.status === 'rest' || day.status === 'pending' || day.status === 'holiday';
  }

  /** 485 → "8:05 h" */
  hours(minutes: number): string {
    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')} h`;
  }

  private anchorIso(): string {
    return this.anchor.toLocaleDateString('en-CA');
  }

  private labelFor(stats: EmployeeStats): string {
    const from = new Date(`${stats.period.from}T12:00:00`);
    const to = new Date(`${stats.period.to}T12:00:00`);
    const format = (date: Date, options: Intl.DateTimeFormatOptions) => date.toLocaleDateString('es-MX', options);
    return {
      week: `${format(from, { day: 'numeric', month: 'short' })} – ${format(to, { day: 'numeric', month: 'short', year: 'numeric' })}`,
      month: ((m) => m.charAt(0).toUpperCase() + m.slice(1))(format(from, { month: 'long', year: 'numeric' })),
      year: String(from.getFullYear()),
    }[stats.period.type];
  }
}
