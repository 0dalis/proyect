import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, Input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AttendanceRecord, EmployeeRequest } from '../../../models';
import { CHANNEL_LABELS, STATUS_LABELS } from '../../../utils/labels';
import { TzDatePipe } from '../../../utils/tz-date.pipe';

/**
 * Uso: <app-inicio-recientes [records]="checadas" [requests]="solicitudes" [seesTeam]="true"></app-inicio-recientes>
 * Últimas checadas de hoy y solicitudes por revisar (o las propias del empleado).
 */
@Component({
  selector: 'app-inicio-recientes',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, RouterLink, TzDatePipe],
  templateUrl: './inicio-recientes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioRecientesComponent {
  @Input() records: AttendanceRecord[] = [];
  @Input() requests: EmployeeRequest[] = [];
  @Input() seesTeam = false;

  labels = STATUS_LABELS;
  channels = CHANNEL_LABELS;
}
