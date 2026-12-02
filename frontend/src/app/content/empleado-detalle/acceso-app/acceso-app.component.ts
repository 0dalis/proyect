import { DatePipe, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { EmployeeDetail } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { APP_STATUS } from '../../../utils/labels';

/**
 * Interruptor "Acceso a la app": encenderlo pide el correo; apagarlo pide
 * confirmación. Con app activa muestra su usuario y permite reenviar el acceso.
 *   <app-detalle-acceso-app [employee]="e" [canEdit]="..." [canUsers]="..." (updated)="..." (logged)="...">
 */
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
@Component({
  selector: 'app-detalle-acceso-app',
  standalone: true,
  imports: [NgIf, DatePipe, ReactiveFormsModule, RouterLink, HelpTipComponent],
  templateUrl: './acceso-app.component.html',
})
export class DetalleAccesoAppComponent {
  appStatus = APP_STATUS;
  @Input() employee!: EmployeeDetail;
  @Input() canEdit = false;
  @Input() canUsers = false;
  @Output() updated = new EventEmitter<void>();
  @Output() logged = new EventEmitter<void>();

  isFormOpen = false;
  saving = false;
  /** Correo con el que se activará la app (se precarga con el del empleado). */
  email = new FormControl('', { nonNullable: true, validators: [Validators.required, Validators.email] });

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  async toggleApp(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const employee = this.employee;

    if (input.checked) {
      input.checked = false;
      this.email.reset(employee.user?.email ?? employee.email ?? '');
      this.isFormOpen = true;
      return;
    }

    input.checked = true;
    const confirmed = await this.dialog.confirm({
      title: `¿Quitar la app a ${employee.first_name}?`,
      text: 'Se cerrará su sesión en el celular. Podrá seguir checando en el kiosko con su PIN o credencial.',
      confirmText: 'Quitar app',
      variant: 'danger',
    });
    if (confirmed) {
      this.saveApp(false);
    }
  }

  saveApp(enabled: boolean): void {
    const employee = this.employee;
    const email = this.email.value.trim();
    this.saving = true;
    const done = this.dialog.processing();
    this.empleadoService.setAppAccess(employee.public_id, enabled, enabled ? email : undefined).subscribe({
      next: () => {
        done();
        this.saving = false;
        if (enabled) {
          this.toast.success(`Le enviamos a ${email} su código de empresa y una contraseña temporal.`, {
            title: 'App activada',
            icon: 'phone',
          });
        } else {
          this.toast.info(`${employee.first_name} ya no puede usar la app.`, { title: 'App desactivada' });
        }
        this.isFormOpen = false;
        this.updated.emit();
      },
      error: (e) => {
        done();
        this.saving = false;
        this.toast.error(errorMessage(e), { title: 'No se guardó' });
      },
    });
  }

  resendApp(): void {
    const done = this.dialog.processing();
    this.empleadoService.resendAppAccess(this.employee.public_id).subscribe({
      next: ({ message }) => {
        done();
        this.toast.success(message, { title: 'Acceso reenviado', icon: 'envelope-check' });
        this.logged.emit();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}
