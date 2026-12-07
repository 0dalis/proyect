import {
  AfterViewInit,
  Component,
  ElementRef,
  Input,
  OnChanges,
  OnDestroy,
  ViewChild,
} from '@angular/core';
import {
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  Chart,
  ChartConfiguration,
  Filler,
  Legend,
  LinearScale,
  LineController,
  LineElement,
  PieController,
  PointElement,
  Tooltip,
} from 'chart.js';
import { skip, Subscription } from 'rxjs';
import { ThemeService } from '../../../services/theme.service';

Chart.register(
  BarController,
  BarElement,
  LineController,
  LineElement,
  PointElement,
  PieController,
  ArcElement,
  CategoryScale,
  LinearScale,
  Filler,
  Tooltip,
  Legend,
);

export interface ChartSeries {
  label: string;
  data: number[];
  /** Hex (#16a34a) o variable CSS (var(--x)); se resuelve al dibujar. */
  color: string;
}

export interface PieSlice {
  label: string;
  value: number;
  color: string;
}

/**
 * Colores de estado para gráficas: la paleta de src/styles.css (paso 500,
 * el de relleno). Son var(): resolve() los lee del tema al dibujar,
 * así que cambian solos en modo oscuro y si se ajusta la paleta.
 */
export const CHART_COLORS = {
  good: 'var(--color-green-500)', // a tiempo
  warning: 'var(--color-amber-500)', // retardo
  critical: 'var(--color-red-500)', // falta
  excused: 'var(--color-indigo-500)', // permiso (separado de vacaciones)
  info: 'var(--color-sky-500)', // vacaciones / información
  primary: 'var(--color-blue-500)', // azul de marca
  muted: 'var(--color-gray-400)', // gris slate
};
/** Respaldo si una var() no se pudo leer (gris slate). */
const FALLBACK_COLOR = '#94a3b8'; // slate-400

/**
 * Uso:
 *   <app-chart type="line" [labels]="dias" [series]="series" [height]="260" unit=" empleados"></app-chart>
 *   <app-chart type="pie" [slices]="rebanadas" [legend]="false"></app-chart>
 *
 * Inputs: type: 'line' | 'bar' (apiladas) | 'pie' ('line'), labels: string[], series: ChartSeries[],
 *         slices: PieSlice[], height (260), description ('Gráfica', para lectores de pantalla),
 *         legend (true), unit ('' → texto tras el valor en el tooltip).
 * Se redibuja al cambiar los datos o el tema claro/oscuro.
 */
@Component({
  selector: 'app-chart',
  standalone: true,
  template: `
    <div class="relative" [style.height.px]="height">
      <canvas #canvas role="img" [attr.aria-label]="description"></canvas>
    </div>
  `,
  host: { class: 'block' },
})
export class ChartComponent implements AfterViewInit, OnChanges, OnDestroy {
  @Input() type: 'line' | 'bar' | 'pie' = 'line';
  @Input() labels: string[] = [];
  @Input() series: ChartSeries[] = [];
  @Input() slices: PieSlice[] = [];
  @Input() height = 260;
  @Input() description = 'Gráfica';
  /** Leyenda de Chart.js (desactívala si el componente trae la suya). */
  @Input() legend = true;
  /** Texto después del valor en el tooltip, p. ej. " empleados". */
  @Input() unit = '';
  /** Etiquetas del eje X resaltadas en ámbar (p. ej. días debajo de la meta). */
  @Input() flagged: boolean[] = [];
  /** Línea extra al pie del tooltip, una por etiqueta. */
  @Input() footers: string[] = [];

  @ViewChild('canvas') canvas!: ElementRef<HTMLCanvasElement>;

  private chart: Chart | null = null;
  private ready = false;
  private themeSub?: Subscription;

  constructor(
    private theme: ThemeService,
    private host: ElementRef<HTMLElement>,
  ) {}

  ngAfterViewInit(): void {
    this.ready = true;
    this.render();
    // Redibuja al cambiar entre claro y oscuro
    this.themeSub = this.theme.isDark$.pipe(skip(1)).subscribe(() => this.render());
  }

  ngOnChanges(): void {
    if (this.ready) {
      this.render();
    }
  }

  ngOnDestroy(): void {
    this.themeSub?.unsubscribe();
    this.chart?.destroy();
  }

  private render(): void {
    if (!this.canvas) {
      return;
    }
    this.chart?.destroy();
    this.chart = new Chart(this.canvas.nativeElement, this.config());
  }

  private config(): ChartConfiguration {
    const dark = this.theme.isDark;
    // Grises slate del tema (src/styles.css): ejes, cuadrícula y el borde que separa las rebanadas
    const text = this.resolve(dark ? 'var(--color-neutral-300)' : 'var(--color-neutral-600)');
    const grid = this.resolve(dark ? 'var(--color-neutral-800)' : 'var(--color-neutral-200)');
    const surface = dark ? this.resolve('var(--color-neutral-900)') : '#ffffff';
    const font = { family: getComputedStyle(this.host.nativeElement).fontFamily, size: 12 };
    const unit = this.unit;
    const flagged = this.flagged;
    const footers = this.footers;
    const warning = this.resolve(CHART_COLORS.warning);
    const legend = {
      display: this.legend,
      position: 'bottom' as const,
      labels: { color: text, font, usePointStyle: true, boxWidth: 8, padding: 14 },
    };

    if (this.type === 'pie') {
      const slices = this.slices.filter((slice) => slice.value > 0);
      const total = slices.reduce((sum, slice) => sum + slice.value, 0);
      return {
        type: 'pie',
        data: {
          labels: slices.map((slice) => slice.label),
          datasets: [
            {
              data: slices.map((slice) => slice.value),
              backgroundColor: slices.map((slice) => this.resolve(slice.color)),
              // 2px de separación con el color de la superficie
              borderColor: surface,
              borderWidth: 2,
              hoverOffset: 6,
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend,
            tooltip: {
              callbacks: {
                label: (ctx) => {
                  const value = Number(ctx.raw);
                  const percent = total ? Math.round((value / total) * 100) : 0;
                  return ` ${ctx.label}: ${value}${unit} (${percent}%)`;
                },
              },
            },
          },
        },
      };
    }

    const bar = this.type === 'bar';
    return {
      type: bar ? 'bar' : 'line',
      data: {
        labels: this.labels,
        datasets: this.series.map((serie) => {
          const color = this.resolve(serie.color);
          // Barras apiladas: cada día es una columna; no hay curva que invente valores entre días
          if (bar) {
            return { label: serie.label, data: serie.data, backgroundColor: color, borderRadius: 3, maxBarThickness: 22 };
          }
          return {
            label: serie.label,
            data: serie.data,
            borderColor: color,
            backgroundColor: this.alpha(color, 0.2),
            pointBackgroundColor: color,
            pointBorderColor: surface,
            pointBorderWidth: 2,
            pointRadius: 4,
            pointHoverRadius: 6,
            borderWidth: 2,
            tension: 0.3,
            fill: this.series.length === 1,
          };
        }),
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend,
          tooltip: {
            callbacks: {
              label: (ctx) => ` ${ctx.dataset.label}: ${ctx.raw}${unit}`,
              footer: (items) => footers[items[0]?.dataIndex] ?? '',
            },
          },
        },
        scales: {
          x: {
            stacked: bar,
            grid: { display: false },
            ticks: {
              color: (ctx) => (flagged[ctx.index] ? warning : text),
              font: (ctx) => (flagged[ctx.index] ? { ...font, weight: 'bold' } : font),
            },
          },
          y: {
            stacked: bar,
            beginAtZero: true,
            grid: { color: grid },
            border: { display: false },
            ticks: { color: text, font, precision: 0 },
          },
        },
      },
    };
  }

  /** var(--x) → valor real del tema actual. */
  private resolve(color: string): string {
    const match = /^var\((--[^,)]+)(?:,\s*([^)]+))?\)$/.exec(color.trim());
    if (!match) {
      return color;
    }
    const value = getComputedStyle(this.host.nativeElement).getPropertyValue(match[1]).trim();
    return value || match[2] || FALLBACK_COLOR;
  }

  private alpha(color: string, amount: number): string {
    return /^#[0-9a-f]{6}$/i.test(color)
      ? color + Math.round(amount * 255).toString(16).padStart(2, '0')
      : color;
  }
}
