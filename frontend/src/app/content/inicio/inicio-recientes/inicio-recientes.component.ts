import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AttendanceRecord, EmployeeRequest } from '../../../models';
import { CHANNEL_LABELS, STATUS_LABELS } from '../../../utils/labels';
import { TzDatePipe } from '../../../utils/tz-date.pipe';

/**
 * Uso: <app-inicio-recientes [records]="checadas" [requests]="solicitudes" [seesTeam]="true"></app-inicio-recientes>
 * Una tarjeta con pestañas: solicitudes por revisar (o las propias del empleado)
 * y las últimas checadas de hoy.
 */
@Component({
  selector: 'app-inicio-recientes',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, RouterLink, TzDatePipe],
  templateUrl: './inicio-recientes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioRecientesComponent implements OnChanges {
  @Input() records: AttendanceRecord[] = [];
  @Input() requests: EmployeeRequest[] = [];
  @Input() seesTeam = false;

  labels = STATUS_LABELS;
  channels = CHANNEL_LABELS;
  tab: 'requests' | 'records' = 'requests';

  tabs: { key: 'requests' | 'records'; label: string; count: number }[] = [];

  ngOnChanges(): void {
    this.tabs = [
      { key: 'requests', label: this.seesTeam ? 'Por revisar' : 'Mis solicitudes', count: this.seesTeam ? this.requests.length : 0 },
      { key: 'records', label: 'Checadas de hoy', count: 0 },
    ];
  }
}
