import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { DashboardData, TeamGroup } from '../../../models';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { StatusChartComponent } from '../../shippets/status-chart/status-chart.component';
import { TEAM_STATE_META, TEAM_STATE_ORDER } from '../team-states';

interface Slice {
  label: string;
  value: number;
  percent: number;
  color: string;
}

interface GroupSegment {
  value: number;
  width: number;
  color: string;
  label: string;
}

/**
 * Uso: <app-inicio-mes [data]="data"></app-inicio-mes>
 * Entradas de 14 días, el mes en medio anillo (asistencia al centro) y una fila
 * con oficinas/turnos y vacaciones próximas, solo si hay algo que mostrar.
 */
@Component({
  selector: 'app-inicio-mes',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, HelpTipComponent, StatusChartComponent],
  templateUrl: './inicio-mes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioMesComponent implements OnChanges {
  @Input() data!: DashboardData;

  monthSlices: Slice[] = [];
  /** Tramos del medio anillo, en % del arco (pathLength = 100). */
  arcs: (Slice & { offset: number; length: number })[] = [];
  gaugeLabel = '';
  legend: { label: string; color: string }[] = [];
  blocks: { title: string; groups: (TeamGroup & { segments: GroupSegment[] })[] }[] = [];

  ngOnChanges(): void {
    const month = this.data.month;
    const meta = TEAM_STATE_META;
    const slices = [
      { label: 'A tiempo', value: Math.max(0, month.worked_days - month.lates), color: meta.on_time.color },
      { label: 'Retardos', value: month.lates, color: meta.late.color },
      { label: 'Faltas', value: month.absences, color: meta.missing.color },
      { label: 'Permisos', value: month.excused_days, color: meta.vacation.color },
    ].filter((slice) => slice.label !== 'Permisos' || slice.value > 0);
    const total = slices.reduce((sum, slice) => sum + slice.value, 0);
    this.monthSlices = slices.map((slice) => ({ ...slice, percent: total ? Math.round((slice.value / total) * 100) : 0 }));

    // Medio anillo: cada resultado ocupa su parte del arco, con 0.8% de separación
    let offset = 0;
    this.arcs = this.monthSlices
      .filter((slice) => slice.value > 0)
      .map((slice) => {
        const span = (slice.value / total) * 100;
        const arc = { ...slice, offset, length: Math.max(0, span - 0.8) };
        offset += span;
        return arc;
      });
    this.gaugeLabel = `Asistencia del mes: ${month.attendance_rate ?? 'sin datos'}%. ` + this.monthSlices.map((s) => `${s.label}: ${s.value}`).join(', ');

    // Por oficina y por turno: vacíos si la empresa tiene solo uno
    const labels = this.data.team.labels;
    this.legend = TEAM_STATE_ORDER.filter((state) => this.data.team.counts[state]).map((state) => ({
      label: labels[state] ?? state,
      color: meta[state].color,
    }));
    this.blocks = [
      { title: 'Por oficina', groups: this.data.team.by_office },
      { title: 'Por turno', groups: this.data.team.by_shift },
    ]
      .filter((block) => block.groups.length)
      .map((block) => ({
        title: block.title,
        groups: block.groups.map((group) => ({
          ...group,
          segments: TEAM_STATE_ORDER.filter((state) => group.counts[state] > 0).map((state) => ({
            value: group.counts[state],
            width: (group.counts[state] / group.total) * 100,
            color: meta[state].color,
            label: labels[state] ?? state,
          })),
        })),
      }));
  }
}
