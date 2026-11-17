import { DatePipe, LowerCasePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DashboardData, TeamGroup, TeamPerson, TeamState } from '../../../models';
import { PieChartComponent, PieChartSlice } from '../../shippets/pie-chart/pie-chart.component';
import { TEAM_STATE_META, TEAM_STATE_ORDER } from '../team-states';

/** Tipos de solicitud pendientes, en el orden de la tarjeta. */
const REQUEST_TYPES: { key: string; label: string }[] = [
  { key: 'vacation', label: 'Vacaciones' },
  { key: 'leave', label: 'Permisos' },
  { key: 'justification', label: 'Justificaciones' },
  { key: 'late_arrival', label: 'Llegadas tarde' },
  { key: 'early_departure', label: 'Salidas anticipadas' },
];

interface Segment {
  state: TeamState;
  value: number;
  width: number;
  color: string;
  label: string;
  percent?: number;
}

/** Minúsculas y sin acentos, para buscar por nombre. */
const fold = (text: string) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Uso: <app-inicio-equipo [data]="data"></app-inicio-equipo>
 * Cómo va el día del equipo: tarjetas, barra (o pastel) por estado filtrable
 * por turno, ficha de cada empleado y barras por oficina y por turno.
 */
@Component({
  selector: 'app-inicio-equipo',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, LowerCasePipe, FormsModule, RouterLink, PieChartComponent],
  templateUrl: './inicio-equipo.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioEquipoComponent implements OnChanges {
  @Input() data!: DashboardData;

  stateMeta = TEAM_STATE_META;
  stateOrder = TEAM_STATE_ORDER;
  todaySlices: PieChartSlice[] = [];
  todaySegments: Segment[] = [];
  chartType: 'bar' | 'pie' = 'bar';
  /** '' = todos (todos los turnos y los que no tienen turno). */
  shift = '';
  search = '';
  shifts: string[] = [];
  private scoped: TeamPerson[] = [];
  attendancePercent: number | null = null;
  todaySummary = '';
  pendingByType: { key: string; label: string; total: number }[] = [];
  blocks: { title: string; groups: (TeamGroup & { segments: Segment[] })[] }[] = [];

  ngOnChanges(): void {
    const team = this.data.team;

    this.shifts = [...new Set(team.people.map((person) => person.shift))].sort();
    if (!this.shifts.includes(this.shift)) this.shift = '';
    this.refresh();

    // Porcentaje de quienes les tocaba trabajar hoy y ya checaron
    this.attendancePercent = team.scheduled ? Math.round((team.registered / team.scheduled) * 100) : null;

    const parts: string[] = [];
    const away = team.counts.vacation + team.counts.leave;
    if (team.counts.missing) parts.push(`${team.counts.missing} sin registro`);
    if (away) parts.push(`${away} con vacaciones o permiso`);
    if (team.counts.upcoming) parts.push(`${team.counts.upcoming} aún no es su hora`);
    this.todaySummary = parts.join(' · ');

    const pending = this.data.pending_by_type ?? {};
    this.pendingByType = REQUEST_TYPES.map((type) => ({ ...type, total: pending[type.key] ?? 0 })).filter(
      (type) => type.total > 0,
    );

    // Por oficina y por turno: vacíos si la empresa tiene solo uno
    this.blocks = [
      { title: 'Por oficina', groups: team.by_office },
      { title: 'Por turno', groups: team.by_shift },
    ]
      .filter((block) => block.groups.length)
      .map((block) => ({
        title: block.title,
        groups: block.groups.map((group) => ({ ...group, segments: this.segments(group) })),
      }));
  }

  /** Recalcula la barra y el pastel para el turno elegido. */
  refresh(): void {
    const team = this.data.team;
    this.scoped = this.shift ? team.people.filter((person) => person.shift === this.shift) : team.people;
    const counts = Object.fromEntries(
      TEAM_STATE_ORDER.map((state) => [state, this.scoped.filter((person) => person.state === state).length]),
    ) as Record<TeamState, number>;

    this.todaySegments = this.scoped.length
      ? this.segments({ name: '', total: this.scoped.length, scheduled: 0, registered: 0, counts }).map((segment) => ({
          ...segment,
          percent: Math.round(segment.width),
        }))
      : [];
    this.todaySlices = TEAM_STATE_ORDER.map((state) => ({
      key: state,
      label: team.labels[state],
      value: counts[state],
      color: TEAM_STATE_META[state].color,
      icon: TEAM_STATE_META[state].icon,
    }));
  }

  /** Empleados del turno elegido que coinciden con la búsqueda. */
  get people(): TeamPerson[] {
    const term = fold(this.search.trim());
    return term ? this.scoped.filter((person) => fold(person.name).includes(term)) : this.scoped;
  }

  clearFilters(): void {
    this.search = '';
    this.shift = '';
    this.refresh();
  }

  /** Segmentos de la barra apilada de una oficina o turno. */
  private segments(group: TeamGroup): Segment[] {
    return TEAM_STATE_ORDER.filter((state) => group.counts[state] > 0).map((state) => ({
      state,
      value: group.counts[state],
      width: (group.counts[state] / group.total) * 100,
      color: TEAM_STATE_META[state].color,
      label: this.data.team.labels[state] ?? state,
    }));
  }
}
