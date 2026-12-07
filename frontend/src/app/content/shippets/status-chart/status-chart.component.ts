import { formatDate, NgFor, NgIf, TitleCasePipe } from '@angular/common';
import { Component, Inject, Input, LOCALE_ID, OnChanges } from '@angular/core';
import { CHART_COLORS, ChartComponent, ChartSeries } from '../chart/chart.component';

/**
 * Un punto por día (`day`) o con etiqueta propia (`label`, p. ej. "sep").
 * `excused` (vacaciones / permisos) es opcional.
 */
export interface StatusPoint {
  day?: string;
  label?: string;
  on_time: number;
  late: number;
  absent: number;
  excused?: number;
}

type SeriesKey = 'on_time' | 'late' | 'absent' | 'excused';

const ALL_SERIES: { key: SeriesKey; label: string; color: string }[] = [
  { key: 'on_time', label: 'A tiempo', color: CHART_COLORS.good },
  { key: 'late', label: 'Retardo', color: CHART_COLORS.warning },
  { key: 'absent', label: 'Falta', color: CHART_COLORS.critical },
  // Mismo cian que "Vacaciones o permiso" en la gráfica de pastel del inicio
  { key: 'excused', label: 'Vacaciones / permiso', color: CHART_COLORS.info },
];

/**
 * Uso:
 *   <app-status-chart [data]="puntos" description="Asistencia de la semana" [height]="240"></app-status-chart>
 *
 * Inputs: data: StatusPoint[] (obligatorio), description ('Entradas por día'), height (240).
 * Una línea por estado (a tiempo, retardo, falta y, si hay datos, vacaciones),
 * con botón "Ver tabla".
 */
@Component({
  selector: 'app-status-chart',
  standalone: true,
  imports: [NgFor, NgIf, TitleCasePipe, ChartComponent],
  templateUrl: './status-chart.component.html',
  styleUrl: './status-chart.component.css',
})
export class StatusChartComponent implements OnChanges {
  @Input() data: StatusPoint[] = [];
  @Input() description = 'Entradas por día';
  @Input() height = 240;
  @Input() type: 'line' | 'bar' = 'line';
  /** Meta de asistencia (%): los días debajo se marcan en ámbar. */
  @Input() goal: number | null = null;

  showTable = false;
  keys = ALL_SERIES;
  labels: string[] = [];
  series: ChartSeries[] = [];
  flagged: boolean[] = [];
  footers: string[] = [];
  rows: { point: StatusPoint; long: string }[] = [];

  constructor(@Inject(LOCALE_ID) private locale: string) {}

  ngOnChanges(): void {
    // La serie de vacaciones solo aparece si hay datos
    this.keys = ALL_SERIES.filter((s) => s.key !== 'excused' || this.data.some((p) => (p.excused ?? 0) > 0));
    this.labels = this.data.map((point) => this.label(point, 'd MMM'));
    this.series = this.keys.map((serie) => ({
      label: serie.label,
      color: serie.color,
      data: this.data.map((point) => point[serie.key] ?? 0),
    }));
    this.rows = this.data.map((point) => ({ point, long: this.label(point, 'EEEE d MMM') }));

    // Asistencia del día = entraron / debían entrar (vacaciones y permisos no cuentan).
    // Hoy no se juzga: el día no termina y su "retardo" incluye a quien aún no entra.
    const today = new Date().toLocaleDateString('en-CA');
    const rates = this.data.map((point) => {
      const due = point.on_time + point.late + point.absent;
      if (point.day === today) return null;
      return due ? Math.round(((point.on_time + point.late) / due) * 100) : null;
    });
    const goal = this.goal;
    this.flagged = rates.map((rate) => goal !== null && rate !== null && rate < goal);
    this.footers = goal === null ? [] : rates.map((rate, i) =>
      rate === null ? '' : `Asistencia ${rate}%` + (this.flagged[i] ? ` · debajo de la meta (${goal}%)` : ''),
    );
  }

  value(point: StatusPoint, key: SeriesKey): number {
    return point[key] ?? 0;
  }

  private label(point: StatusPoint, format: string): string {
    return point.label ?? (point.day ? formatDate(point.day, format, this.locale) : '');
  }
}
