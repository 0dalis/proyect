import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DashboardData, TeamPerson, TeamState } from '../../../models';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { initialsOf } from '../../shippets/image-upload/image-upload.component';
import { TEAM_STATE_META, TEAM_STATE_ORDER } from '../team-states';

export interface Segment {
  state: TeamState;
  value: number;
  width: number;
  color: string;
  label: string;
  percent: number;
}

/** Tonos suaves para avatares sin foto, por posición: los vecinos nunca se repiten. */
const AVATAR_TONES = [
  'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-200',
  'bg-violet-100 text-violet-700 dark:bg-violet-900 dark:text-violet-200',
  'bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-200',
];

/** Minúsculas y sin acentos, para buscar por nombre. */
const fold = (text: string) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Uso: <app-inicio-equipo [data]="data"> columna lateral </app-inicio-equipo>
 * Cómo va el día del equipo: KPIs, dona por estado (clic para filtrar) y la
 * lista de quién ya entró, llegó tarde o falta. Lo proyectado va a la derecha.
 */
@Component({
  selector: 'app-inicio-equipo',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, FormsModule, RouterLink, HelpTipComponent],
  templateUrl: './inicio-equipo.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioEquipoComponent implements OnChanges {
  @Input() data!: DashboardData;

  stateMeta = TEAM_STATE_META;
  todaySegments: Segment[] = [];
  /** '' = todos (todos los turnos y los que no tienen turno). */
  shift = '';
  stateFilter: TeamState | '' = '';
  search = '';
  /** Tramos de la dona, en % de la circunferencia (pathLength = 100). */
  arcs: (Segment & { offset: number; length: number })[] = [];
  donutLabel = '';
  registeredInScope = 0;
  shifts: string[] = [];
  private scoped: TeamPerson[] = [];
  /** Empleados del turno y estado elegidos que coinciden con la búsqueda. */
  people: TeamPerson[] = [];
  attendancePercent: number | null = null;
  /** De las entradas de hoy, cuántas fueron con retardo. */
  latePercent: number | null = null;
  /** Quienes están en la oficina ahora; se muestran los primeros 3 como avatares. */
  inOffice: TeamPerson[] = [];
  initials = initialsOf;
  tones = AVATAR_TONES;

  ngOnChanges(): void {
    const team = this.data.team;
    this.shifts = [...new Set(team.people.map((person) => person.shift))].sort();
    if (!this.shifts.includes(this.shift)) this.shift = '';
    this.refresh();
    // Porcentaje de quienes les tocaba trabajar hoy y ya checaron
    this.attendancePercent = team.scheduled ? Math.round((team.registered / team.scheduled) * 100) : null;
    this.latePercent = team.registered ? Math.round((team.counts.late / team.registered) * 100) : null;
    this.inOffice = team.people.filter((person) => person.in_office);
  }

  get scopedCount(): number {
    return this.scoped.length;
  }

  /** Recalcula la barra para el turno elegido. */
  refresh(): void {
    const team = this.data.team;
    this.scoped = this.shift ? team.people.filter((person) => person.shift === this.shift) : team.people;
    const total = this.scoped.length;
    this.todaySegments = TEAM_STATE_ORDER.map((state) => {
      const value = this.scoped.filter((person) => person.state === state).length;
      const width = total ? (value / total) * 100 : 0;
      return { state, value, width, percent: Math.round(width), color: TEAM_STATE_META[state].color, label: team.labels[state] ?? state };
    }).filter((segment) => segment.value > 0);

    let offset = 0;
    this.arcs = this.todaySegments.map((segment) => {
      // 0.8% de separación entre tramos (sin separación si es uno solo)
      const arc = { ...segment, offset, length: this.todaySegments.length > 1 ? Math.max(0, segment.width - 0.8) : 100 };
      offset += segment.width;
      return arc;
    });
    this.registeredInScope = this.scoped.filter((person) => person.state === 'on_time' || person.state === 'late').length;
    this.donutLabel = `${this.registeredInScope} de ${total} ya entraron. ` + this.todaySegments.map((s) => `${s.label}: ${s.value}`).join(', ');
    if (this.stateFilter && !this.todaySegments.some((s) => s.state === this.stateFilter)) this.stateFilter = '';
    this.filterPeople();
  }

  /** Clic en un estado del desglose: muestra solo esos empleados. */
  toggleState(state: TeamState): void {
    this.stateFilter = this.stateFilter === state ? '' : state;
    this.filterPeople();
  }

  filterPeople(): void {
    const term = fold(this.search.trim());
    this.people = this.scoped.filter(
      (person) => (!this.stateFilter || person.state === this.stateFilter) && (!term || fold(person.name).includes(term)),
    );
  }

  clearFilters(): void {
    this.search = '';
    this.shift = '';
    this.stateFilter = '';
    this.refresh();
  }
}
