import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AttendanceRecord, EmployeeRequest } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { SolicitudService } from '../../../services/solicitud.service';
import { ToastService } from '../../../services/toast.service';
import { CHANNEL_LABELS, REQUEST_TYPE_LABELS, STATUS_LABELS } from '../../../utils/labels';
import { reviewRequest } from '../../../utils/review-request';
import { TzDatePipe } from '../../../utils/tz-date.pipe';
import { ModalComponent } from '../../shippets/modal/modal.component';

/**
 * Uso: <app-inicio-recientes [records]="checadas" [requests]="solicitudes" [seesTeam]="true"></app-inicio-recientes>
 * Una tarjeta con pestañas: solicitudes por revisar (o las propias del empleado)
 * y las últimas checadas de hoy. "Revisar" abre la solicitud y avisa con
 * (reviewed) para que el inicio recargue contadores y lista.
 */
@Component({
  selector: 'app-inicio-recientes',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, RouterLink, TzDatePipe, ModalComponent],
  templateUrl: './inicio-recientes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioRecientesComponent implements OnChanges {
  @Input() records: AttendanceRecord[] = [];
  @Input() requests: EmployeeRequest[] = [];
  @Input() seesTeam = false;
  @Output() reviewed = new EventEmitter<void>();

  labels = STATUS_LABELS;
  types: Record<string, string> = REQUEST_TYPE_LABELS;
  /** Solicitud abierta en "Revisar". */
  selected: EmployeeRequest | null = null;
  channels = CHANNEL_LABELS;
  tab: 'requests' | 'records' = 'requests';

  tabs: { key: 'requests' | 'records'; label: string; count: number }[] = [];

  constructor(
    private auth: AuthService,
    private dialog: DialogService,
    private toast: ToastService,
    private solicitudService: SolicitudService,
  ) {}

  async review(request: EmployeeRequest, decision: 'approved' | 'rejected'): Promise<void> {
    const deps = { dialog: this.dialog, toast: this.toast, solicitudes: this.solicitudService, isOwner: this.auth.isOwner() };
    if (await reviewRequest(deps, request, decision)) {
      this.selected = null;
      this.reviewed.emit();
    }
  }

  ngOnChanges(): void {
    this.tabs = [
      { key: 'requests', label: this.seesTeam ? 'Por revisar' : 'Mis solicitudes', count: this.seesTeam ? this.requests.length : 0 },
      { key: 'records', label: 'Checadas de hoy', count: 0 },
    ];
  }
}
