import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnInit, Output } from '@angular/core';
import { EmployeeDay, EmployeeStats, StatsPeriod } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';
import { StatusChartComponent, StatusPoint } from '../../shippets/status-chart/status-chart.component';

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
 * Asistencia por semana, mes o año: métricas, gráfica y tabla de días.
 * "Reporte PDF" avisa al padre, que agrega la foto del calendario.
 *   <app-detalle-estadisticas [key]="e.public_id" [firstName]="e.first_name" (report)="downloadReport($event)">
 */
@Component({
  selector: 'app-detalle-estadisticas',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, SkeletonComponent, StatusChartComponent],
  templateUrl: './estadisticas.component.html',
})
export class DetalleEstadisticasComponent implements OnInit {
  @Input() key = '';
  @Input() firstName = '';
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
        this.visibleDays = stats.days.filter((d) => d.status !== 'not_employed').reverse();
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
      month: format(from, { month: 'long', year: 'numeric' }),
      year: String(from.getFullYear()),
    }[stats.period.type];
  }
}
