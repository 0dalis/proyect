import type { Period } from './period';

/**
 * Periodos de nómina válidos (los mismos que acepta el backend al cerrar):
 * semana lunes-domingo, quincena 1-15 / 16-fin de mes, mes calendario y año
 * (este último solo para consultar).
 */
export type PayrollMode = 'week' | 'fortnight' | 'month' | 'year';

export interface PayrollPeriodOption {
  period: Period;
  label: string;
}

const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const SHORT = MONTHS.map((m) => m.slice(0, 3) + '.');

const iso = (d: Date) => d.toLocaleDateString('en-CA');
const parse = (value: string) => {
  const [y, m, d] = value.split('-').map(Number);
  return new Date(y, m - 1, d);
};
const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

/** Periodo del modo que contiene la fecha. */
export function periodContaining(mode: PayrollMode, date: Date): Period {
  const y = date.getFullYear();
  const m = date.getMonth();

  switch (mode) {
    case 'week': {
      const monday = new Date(y, m, date.getDate() - ((date.getDay() + 6) % 7));
      return { from: iso(monday), to: iso(new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + 6)) };
    }
    case 'fortnight':
      return date.getDate() <= 15
        ? { from: iso(new Date(y, m, 1)), to: iso(new Date(y, m, 15)) }
        : { from: iso(new Date(y, m, 16)), to: iso(new Date(y, m + 1, 0)) };
    case 'month':
      return { from: iso(new Date(y, m, 1)), to: iso(new Date(y, m + 1, 0)) };
    default:
      return { from: iso(new Date(y, 0, 1)), to: iso(new Date(y, 11, 31)) };
  }
}

/** El periodo anterior (-1) o siguiente (+1) del mismo modo. */
export function shiftPeriod(mode: PayrollMode, period: Period, step: 1 | -1): Period {
  const anchor = step < 0 ? parse(period.from) : parse(period.to);
  anchor.setDate(anchor.getDate() + step);
  return periodContaining(mode, anchor);
}

/** "Semana del 9 al 15 de nov. 2026", "1.ª quincena de noviembre 2026 (1–15)", "Noviembre 2026", "2026" */
export function periodLabel(mode: PayrollMode, period: Period): string {
  const from = parse(period.from);
  const to = parse(period.to);

  switch (mode) {
    case 'week':
      return from.getMonth() === to.getMonth()
        ? `Semana del ${from.getDate()} al ${to.getDate()} de ${SHORT[to.getMonth()]} ${to.getFullYear()}`
        : `Semana del ${from.getDate()} ${SHORT[from.getMonth()]} al ${to.getDate()} ${SHORT[to.getMonth()]} ${to.getFullYear()}`;
    case 'fortnight':
      return `${from.getDate() === 1 ? '1.ª' : '2.ª'} quincena de ${MONTHS[from.getMonth()]} ${from.getFullYear()} (${from.getDate()}–${to.getDate()})`;
    case 'month':
      return `${capitalize(MONTHS[from.getMonth()])} ${from.getFullYear()}`;
    default:
      return `${from.getFullYear()}`;
  }
}

/** Lista para el selector: del periodo actual hacia atrás (nunca futuros). */
export function periodOptions(mode: PayrollMode, today = new Date()): PayrollPeriodOption[] {
  const count = { week: 26, fortnight: 24, month: 24, year: 5 }[mode];
  const options: PayrollPeriodOption[] = [];
  let period = periodContaining(mode, today);

  for (let i = 0; i < count; i++) {
    options.push({ period, label: periodLabel(mode, period) });
    period = shiftPeriod(mode, period, -1);
  }

  return options;
}

/** Modo que corresponde a un rango (para abrir la pantalla con el modo correcto). */
export function modeOf(period: Period): PayrollMode | null {
  const modes: PayrollMode[] = ['week', 'fortnight', 'month', 'year'];
  return modes.find((mode) => {
    const p = periodContaining(mode, parse(period.from));
    return p.from === period.from && p.to === period.to;
  }) ?? null;
}
