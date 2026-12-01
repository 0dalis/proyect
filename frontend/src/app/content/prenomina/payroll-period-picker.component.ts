import { NgClass, NgFor, NgIf } from '@angular/common';
import { Component, ElementRef, EventEmitter, HostListener, Input, OnChanges, Output } from '@angular/core';
import { Period } from '../../utils/period';
import { modeOf, PayrollMode, periodContaining, periodLabel, shiftPeriod } from '../../utils/payroll-period';

interface CalendarDay {
  iso: string;
  day: number;
  inMonth: boolean;
  /** Periodo (semana o quincena) al que pertenece el día: se resalta completo al pasar el mouse. */
  period: Period;
  blocked: boolean;
  /** Antes del inicio de la empresa: gris, sin datos. */
  noData: boolean;
}

const MONTHS = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
const iso = (d: Date) => d.toLocaleDateString('en-CA');
const parse = (value: string) => new Date(value + 'T00:00:00');

/**
 * Uso:
 *   <app-payroll-period-picker [period]="period" (periodChange)="changePeriod($event)" (modeChange)="mode = $event"></app-payroll-period-picker>
 *
 * Selector de la pre-nómina con calendario: solo periodos válidos (semana
 * lunes-domingo, quincena 1-15 / 16-fin, mes o año) y nunca futuros. En
 * semana y quincena, al pasar el mouse se resalta el periodo completo.
 */
@Component({
  selector: 'app-payroll-period-picker',
  standalone: true,
  imports: [NgFor, NgIf, NgClass],
  templateUrl: './payroll-period-picker.component.html',
})
export class PayrollPeriodPickerComponent implements OnChanges {
  @Input() period!: Period;
  /** Inicio de la empresa (yyyy-mm-dd): no se ofrecen periodos que terminan antes. */
  @Input() minDate: string | null = null;
  @Output() periodChange = new EventEmitter<Period>();
  @Output() modeChange = new EventEmitter<PayrollMode>();

  modes: { value: PayrollMode; label: string }[] = [
    { value: 'week', label: 'Semana' },
    { value: 'fortnight', label: 'Quincena' },
    { value: 'month', label: 'Mes' },
    { value: 'year', label: 'Año' },
  ];
  weekdays = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
  monthNames = MONTHS;
  mode: PayrollMode = 'fortnight';

  open = false;
  /** Mes (semana/quincena) o año (mes) que muestra el calendario. */
  viewYear = new Date().getFullYear();
  viewMonth = new Date().getMonth();
  /** Inicio del periodo bajo el mouse. */
  hovered: string | null = null;

  private readonly today = iso(new Date());

  constructor(private host: ElementRef<HTMLElement>) {}

  ngOnChanges(): void {
    const mode = modeOf(this.period);
    if (!mode) {
      // Un rango que no es periodo válido: se usa la quincena que lo contiene
      this.emit(periodContaining('fortnight', parse(this.period.from)));
      return;
    }
    if (mode !== this.mode) {
      this.mode = mode;
      this.modeChange.emit(mode);
    }
  }

  get label(): string {
    return periodLabel(this.mode, this.period);
  }

  get isCurrent(): boolean {
    return this.period.from === periodContaining(this.mode, new Date()).from;
  }

  /** Futuro: no se puede elegir. */
  isBlocked(period: Period): boolean {
    return period.from > this.today;
  }

  /** Terminó antes de que existiera la empresa: se puede ver, en gris y sin datos. */
  isBeforeStart(period: Period): boolean {
    return !!this.minDate && period.to < this.minDate;
  }

  setMode(mode: PayrollMode): void {
    this.mode = mode;
    this.modeChange.emit(mode);
    const anchor = this.period.from > this.today ? this.today : this.period.from;
    this.emit(periodContaining(mode, parse(anchor)));
    if (this.open) {
      this.rebuild();
    }
  }

  step(direction: 1 | -1): void {
    if (direction === 1 && this.isCurrent) {
      return;
    }
    this.emit(shiftPeriod(this.mode, this.period, direction));
  }

  toggle(): void {
    this.open = !this.open;
    if (this.open) {
      const from = parse(this.period.from);
      this.viewYear = from.getFullYear();
      this.viewMonth = from.getMonth();
      this.hovered = null;
      this.rebuild();
    }
  }

  /**
   * Días, meses y años se calculan solo al abrir o cambiar de mes/modo. Si se
   * recalcularan en cada ciclo (getter), Angular recrearía los botones con cada
   * hover y el clic se perdería entre presionar y soltar el mouse.
   */
  calendarWeeks: CalendarDay[][] = [];
  monthCells: { label: string; period: Period; blocked: boolean; noData: boolean }[] = [];
  yearCells: { label: string; period: Period; blocked: boolean; noData: boolean }[] = [];

  trackDay = (_: number, day: CalendarDay) => day.iso;
  trackWeek = (_: number, week: CalendarDay[]) => week[0].iso;
  trackCell = (_: number, cell: { period: Period }) => cell.period.from;

  private rebuild(): void {
    this.calendarWeeks = this.buildWeeks();
    this.monthCells = this.buildMonths();
    this.yearCells = this.buildYears();
  }

  // --- Semana y quincena: calendario del mes ---

  private buildWeeks(): CalendarDay[][] {
    const first = new Date(this.viewYear, this.viewMonth, 1);
    const start = new Date(first);
    start.setDate(1 - ((first.getDay() + 6) % 7));
    const weeks: CalendarDay[][] = [];

    for (let w = 0; w < 6; w++) {
      const week: CalendarDay[] = [];
      for (let d = 0; d < 7; d++) {
        const date = new Date(start.getFullYear(), start.getMonth(), start.getDate() + w * 7 + d);
        const period = periodContaining(this.mode, date);
        week.push({ iso: iso(date), day: date.getDate(), inMonth: date.getMonth() === this.viewMonth, period, blocked: this.isBlocked(period), noData: this.isBeforeStart(period) });
      }
      // La última fila completa fuera del mes no se muestra
      if (w > 3 && week.every((day) => !day.inMonth)) {
        break;
      }
      weeks.push(week);
    }

    return weeks;
  }

  get monthTitle(): string {
    return `${MONTHS[this.viewMonth]} ${this.viewYear}`;
  }

  /** ±1 mes (semana/quincena) o ±12 (cambia de año en la vista de meses). */
  moveMonth(step: number): void {
    const date = new Date(this.viewYear, this.viewMonth + step, 1);
    this.viewYear = date.getFullYear();
    this.viewMonth = date.getMonth();
    this.rebuild();
  }

  /** En quincena, los días de otro mes no pertenecen a la quincena de este mes: no se resaltan. */
  dayDisabled(day: CalendarDay): boolean {
    return day.blocked || (this.mode === 'fortnight' && !day.inMonth);
  }

  isSelected(day: CalendarDay): boolean {
    return day.iso >= this.period.from && day.iso <= this.period.to && !(this.mode === 'fortnight' && !day.inMonth);
  }

  isHovered(day: CalendarDay): boolean {
    return !!this.hovered && day.period.from === this.hovered && !this.dayDisabled(day);
  }

  // --- Mes y año: cuadrícula ---

  private buildMonths(): { label: string; period: Period; blocked: boolean; noData: boolean }[] {
    return MONTHS.map((label, m) => {
      const period = periodContaining('month', new Date(this.viewYear, m, 1));
      return { label: label.slice(0, 3), period, blocked: this.isBlocked(period), noData: this.isBeforeStart(period) };
    });
  }

  /** Últimos 12 años; los anteriores a la empresa, en gris. */
  private buildYears(): { label: string; period: Period; blocked: boolean; noData: boolean }[] {
    const current = new Date().getFullYear();
    return Array.from({ length: 12 }, (_, i) => current - 11 + i).map((year) => {
      const period = periodContaining('year', new Date(year, 0, 1));
      return { label: String(year), period, blocked: this.isBlocked(period), noData: this.isBeforeStart(period) };
    });
  }

  /** Mes o año: azul si está elegido; gris si es anterior a la empresa (sin datos). */
  cellClass(cell: { period: Period; noData: boolean }): string {
    const selected = cell.period.from === this.period.from;
    if (cell.noData) {
      return selected
        ? 'bg-neutral-400 font-semibold text-white dark:bg-neutral-600'
        : 'text-neutral-300 hover:bg-neutral-100 dark:text-neutral-600 dark:hover:bg-neutral-800';
    }
    return selected ? 'bg-blue-600 font-semibold text-white' : 'hover:bg-blue-100 dark:hover:bg-blue-950';
  }

  /** La vista actual del calendario tiene algo en gris (para mostrar la leyenda). */
  get showsNoData(): boolean {
    if (this.mode === 'month') {
      return this.monthCells.some((c) => c.noData);
    }
    if (this.mode === 'year') {
      return this.yearCells.some((c) => c.noData);
    }
    return this.calendarWeeks.some((week) => week.some((d) => d.noData && d.inMonth));
  }

  get minDateLabel(): string {
    if (!this.minDate) {
      return '';
    }
    const [y, m, d] = this.minDate.split('-').map(Number);
    return `${d} de ${MONTHS[m - 1].toLowerCase()} de ${y}`;
  }

  canMoveForward(): boolean {
    return this.mode === 'month' ? this.viewYear < new Date().getFullYear() : iso(new Date(this.viewYear, this.viewMonth + 1, 1)) <= this.today;
  }

  choose(period: Period, disabled = false): void {
    if (disabled) {
      return;
    }
    this.emit(period);
    this.open = false;
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (this.open && !this.host.nativeElement.contains(event.target as Node)) {
      this.open = false;
    }
  }

  @HostListener('document:keydown.escape')
  onEscape(): void {
    this.open = false;
  }

  private emit(period: Period): void {
    this.period = period;
    this.periodChange.emit(period);
  }
}
