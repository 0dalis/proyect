import { TeamState } from '../../models';
import { CHART_COLORS } from '../shippets/chart/chart.component';

/**
 * Color e icono de cada estado del día (paleta de src/styles.css).
 * Verde, ámbar y rojo son los de estado (a tiempo, retardo, sin
 * registro); vacaciones en cian y permiso en índigo; los que no trabajan hoy
 * van en los grises slate, de más a menos oscuro. Cada uno lleva icono para
 * no depender solo del color.
 */
export const TEAM_STATE_META: Record<TeamState, { color: string; icon: string }> = {
  on_time: { color: CHART_COLORS.good, icon: 'check-lg' },
  late: { color: CHART_COLORS.warning, icon: 'clock' },
  // Ya pasó su tolerancia y aún no llega: retardo en curso (se vuelve falta en su límite)
  overdue: { color: 'var(--color-amber-300)', icon: 'hourglass-bottom' },
  missing: { color: CHART_COLORS.critical, icon: 'x-lg' },
  vacation: { color: CHART_COLORS.info, icon: 'airplane' },
  leave: { color: CHART_COLORS.excused, icon: 'file-earmark-check' },
  upcoming: { color: 'var(--color-gray-500)', icon: 'hourglass-split' },
  rest: { color: 'var(--color-gray-400)', icon: 'moon' },
  holiday: { color: 'var(--color-gray-300)', icon: 'calendar-heart' },
  no_shift: { color: 'var(--color-gray-200)', icon: 'question-lg' },
  // Nunca ha checado: su registro (y sus faltas) empieza con su primera checada
  not_started: { color: 'var(--color-gray-200)', icon: 'hourglass' },
};

/** Orden de la gráfica y de las barras por oficina / turno. */
export const TEAM_STATE_ORDER: TeamState[] = [
  'on_time',
  'late',
  'overdue',
  'missing',
  'vacation',
  'leave',
  'upcoming',
  'rest',
  'holiday',
  'no_shift',
  'not_started',
];
