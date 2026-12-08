import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

/**
 * "Tu panel": capturas reales del panel (empresa demo DEMO2026) en claro y oscuro.
 * Imágenes en frontend/public/landing/panel-*.webp; si cambia el panel, vuelve a capturarlas.
 */
@Component({
  selector: 'app-landing-panel',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-panel.component.html',
})
export class LandingPanelComponent {
  readonly points = [
    { icon: 'speedometer2', title: 'Así va el día', text: 'Quién ya entró, quién llegó tarde y quién falta hoy, por turno.' },
    { icon: 'cash-coin', title: 'Pre-nómina lista', text: 'Faltas, tiempo extra, festivos y bonos de la quincena ya calculados (Plus y Premium).' },
    { icon: 'inbox', title: 'Solicitudes en un lugar', text: 'Vacaciones, permisos y justificaciones para aprobar o rechazar.' },
  ];
}
