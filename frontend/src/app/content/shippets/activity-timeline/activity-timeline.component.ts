import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, Input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ActivityChange, ActivityLogEntry } from '../../../models';
import { ACTION_STYLES, DEFAULT_ACTION_STYLE, FIELD_LABELS } from '../../../utils/activity';

/**
 * Uso:
 *   <app-activity-timeline [entries]="registros" [actions]="etiquetasDeAccion" [linkEmployees]="true"></app-activity-timeline>
 *
 * Inputs: entries: ActivityLogEntry[] (obligatorio), actions: Record<string, string> (etiqueta de
 *         cada acción, del backend), linkEmployees (false; muestra "Ver empleado").
 * Línea de tiempo de la bitácora: quién, qué y cuándo; los cambios de campos
 * se despliegan con "Ver cambios".
 */
@Component({
  selector: 'app-activity-timeline',
  standalone: true,
  imports: [NgFor, NgIf, DatePipe, RouterLink],
  templateUrl: './activity-timeline.component.html',
  styleUrl: './activity-timeline.component.css',
})
export class ActivityTimelineComponent {
  @Input() entries: ActivityLogEntry[] = [];
  @Input() actions: Record<string, string> = {};
  @Input() linkEmployees = false;

  open = new Set<number>();

  actionLabel(action: string): string {
    return this.actions[action] || action;
  }

  style(action: string) {
    return ACTION_STYLES[action] ?? DEFAULT_ACTION_STYLE;
  }

  toggle(entry: ActivityLogEntry): void {
    if (!entry.changes) {
      return;
    }
    this.open.has(entry.id) ? this.open.delete(entry.id) : this.open.add(entry.id);
  }

  changes(entry: ActivityLogEntry): { field: string; change: ActivityChange }[] {
    return Object.entries(entry.changes ?? {}).map(([field, change]) => ({
      field: FIELD_LABELS[field] ?? field,
      change,
    }));
  }

  format(value: unknown): string {
    if (value === null || value === undefined || value === '') {
      return '—';
    }
    if (typeof value === 'boolean') {
      return value ? 'Sí' : 'No';
    }
    if (Array.isArray(value)) {
      return value.length ? value.join(', ') : '—';
    }
    if (typeof value === 'object') {
      return JSON.stringify(value);
    }
    const text = String(value);
    // Fechas ISO del servidor
    return /^\d{4}-\d{2}-\d{2}T/.test(text) ? new Date(text).toLocaleString('es-MX') : text;
  }
}
