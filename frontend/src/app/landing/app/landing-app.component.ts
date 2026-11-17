import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

/** "Descarga la app": app Android en Google Play, iOS próximamente. */
@Component({
  selector: 'app-landing-app',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-app.component.html',
})
export class LandingAppComponent {
  /** applicationId de mobile/android/app/build.gradle.kts */
  readonly playStoreUrl = 'https://play.google.com/store/apps/details?id=mx.asistcontrol.asistcontrol';
  readonly appModules = ['Checar con huella', 'Vacaciones', 'Permisos', 'Home Office', 'Historial', 'Bonos'];
}
