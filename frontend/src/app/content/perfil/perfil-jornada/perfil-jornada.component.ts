import { NgFor, NgIf } from '@angular/common';
import { Component, Input } from '@angular/core';
import { MySummary } from '../../../models';
import { WEEKDAYS } from '../../../utils/labels';

/** Oficina, turno, tolerancia y las cifras del mes del empleado. */
@Component({
  selector: 'app-perfil-jornada',
  standalone: true,
  imports: [NgIf, NgFor],
  templateUrl: './perfil-jornada.component.html',
  styleUrl: '../perfil-seccion.css',
})
export class PerfilJornadaComponent {
  @Input() summary: MySummary | null = null;

  get days(): string {
    const weekdays = this.summary?.shift.weekdays ?? [];
    return WEEKDAYS.filter((d) => weekdays.includes(d.value))
      .map((d) => d.label.slice(0, 3))
      .join(', ');
  }

  get monthItems(): { label: string; value: number }[] {
    const m = this.summary?.metrics;
    if (!m) return [];
    return [
      { label: 'Días trabajados', value: m.worked_days },
      { label: 'A tiempo', value: m.on_time },
      { label: 'Retardos', value: m.lates },
      { label: 'Faltas', value: m.absences },
      { label: 'Vacaciones / permisos', value: m.excused_days },
    ];
  }
}
