import { DatePipe, NgIf } from '@angular/common';
import { Component, ViewEncapsulation } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { AuthService } from '../../services/auth.service';
import { CalificacionComponent } from './calificacion/calificacion.component';
import { OnboardingComponent } from './onboarding/onboarding.component';
import { PrimerAccesoComponent } from './primer-acceso/primer-acceso.component';
import { SidebarComponent } from './sidebar/sidebar.component';
import { TopbarComponent } from './topbar/topbar.component';

/**
 * Estructura del panel: menú lateral + menú superior + contenido de la ruta.
 * La primera vez del dueño solo se muestra el onboarding, y quien entra con
 * contraseña temporal solo ve el modal para cambiarla.
 */
@Component({
  selector: 'app-panel',
  standalone: true,
  imports: [
    NgIf,
    DatePipe,
    RouterOutlet,
    RouterLink,
    SidebarComponent,
    TopbarComponent,
    OnboardingComponent,
    PrimerAccesoComponent,
    CalificacionComponent,
  ],
  templateUrl: './panel.component.html',
  styleUrl: './panel.component.css',
  // Sin encapsular: el CSS mira el :hover del menú lateral, que vive en otro componente
  encapsulation: ViewEncapsulation.None,
})
export class PanelComponent {
  constructor(public auth: AuthService) {}

  get onboarding(): boolean {
    return !!this.auth.user?.company.onboarding;
  }

  /** Entró con contraseña temporal: primero la cambia y crea su PIN. */
  get firstAccess(): boolean {
    return !!this.auth.user?.must_change_password;
  }

  /** Cobro fallido: a los 3 días la empresa pasa a Free. */
  get pastDueDeadline(): Date | null {
    const since = this.auth.user?.company.past_due_since;
    if (!since) {
      return null;
    }
    const deadline = new Date(since);
    deadline.setDate(deadline.getDate() + 3);
    return deadline;
  }
}
