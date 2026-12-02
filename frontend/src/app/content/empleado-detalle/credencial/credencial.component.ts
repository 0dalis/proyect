import { DatePipe, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { switchMap, tap } from 'rxjs';
import { CredentialCompany, EmployeeDetail } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { saveBlob } from '../../../utils/download';
import { errorMessage } from '../../../utils/error-message';
import { CredentialViewerComponent } from '../../shippets/credential-viewer/credential-viewer.component';

/**
 * Credencial: fechas, vista previa (descargar / imprimir desde el visor) y
 * "Perdió su credencial", que invalida el QR y descarga la nueva.
 *   <app-detalle-credencial [employee]="e" [company]="..." [canKiosks]="..." (updated)="..." (logged)="...">
 */
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
@Component({
  selector: 'app-detalle-credencial',
  standalone: true,
  imports: [NgIf, DatePipe, CredentialViewerComponent, HelpTipComponent],
  templateUrl: './credencial.component.html',
})
export class DetalleCredencialComponent {
  @Input() employee!: EmployeeDetail;
  @Input() company: CredentialCompany | null = null;
  @Input() canKiosks = false;
  @Output() updated = new EventEmitter<void>();
  @Output() logged = new EventEmitter<void>();

  isViewerOpen = false;

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  async reissueBadge(): Promise<void> {
    const employee = this.employee;
    const confirmed = await this.dialog.confirm({
      title: '¿Invalidar la credencial actual?',
      text: `El QR impreso de ${employee.first_name} dejará de funcionar en los kioskos.`,
      confirmText: 'Invalidar y generar nueva',
      variant: 'warning',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.empleadoService
      .reissueBadge(employee.public_id)
      .pipe(
        tap(() => {
          this.toast.success('La credencial anterior ya no funciona.', { title: 'Credencial nueva', icon: 'qr-code' });
          this.updated.emit();
        }),
        // Y de una vez se descarga la nueva para imprimirla
        switchMap(() => this.empleadoService.badge(employee.public_id)),
      )
      .subscribe({
        next: (blob) => {
          done();
          saveBlob(blob, `credencial-${employee.employee_code}.pdf`);
          this.toast.success('Lista para imprimir.', { title: 'Credencial descargada', icon: 'person-badge' });
          this.logged.emit();
        },
        error: (e) => {
          done();
          this.toast.error(errorMessage(e));
        },
      });
  }
}
