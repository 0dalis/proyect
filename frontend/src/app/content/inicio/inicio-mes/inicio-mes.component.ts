import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { RouterLink } from '@angular/router';
import { DashboardData } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { PieChartComponent, PieChartSlice } from '../../shippets/pie-chart/pie-chart.component';
import { StatusChartComponent } from '../../shippets/status-chart/status-chart.component';
import { TEAM_STATE_META } from '../team-states';

/**
 * Uso: <app-inicio-mes [data]="data"></app-inicio-mes>
 * Entradas de 14 días, métricas del mes con la tendencia de puntualidad,
 * pastel del mes, los que más llegan tarde y las vacaciones próximas.
 */
@Component({
  selector: 'app-inicio-mes',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, RouterLink, PieChartComponent, StatusChartComponent],
  templateUrl: './inicio-mes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioMesComponent implements OnChanges {
  @Input() data!: DashboardData;

  monthSlices: PieChartSlice[] = [];
  /** Puntos de puntualidad contra los 30 días anteriores; null si falta un dato. */
  punctualityTrend: number | null = null;

  constructor(public auth: AuthService) {}

  ngOnChanges(): void {
    const month = this.data.month;
    const meta = TEAM_STATE_META;
    this.monthSlices = [
      { key: 'on_time', label: 'A tiempo', value: Math.max(0, month.worked_days - month.lates), color: meta.on_time.color, icon: meta.on_time.icon },
      { key: 'late', label: 'Con retardo', value: month.lates, color: meta.late.color, icon: meta.late.icon },
      { key: 'absent', label: 'Faltas sin justificar', value: month.absences, color: meta.missing.color, icon: meta.missing.icon },
      { key: 'excused', label: 'Vacaciones o permiso', value: month.excused_days, color: meta.vacation.color, icon: meta.vacation.icon },
    ];

    const p = this.data.punctuality;
    this.punctualityTrend = p?.current == null || p.previous == null ? null : p.current - p.previous;
  }
}
