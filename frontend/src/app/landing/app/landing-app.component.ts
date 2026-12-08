import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

// ponytail: mientras Google Play no aprueba la app, el botón lleva a #contacto para pedir el APK. Al aprobarse, regresar el enlace de la tienda.
/** "Descarga la app": Android por APK (Play en revisión), iOS próximamente. */
@Component({
  selector: 'app-landing-app',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-app.component.html',
})
export class LandingAppComponent {
  /** applicationId de mobile/android/app/build.gradle.kts */
  readonly playStoreUrl = 'https://play.google.com/store/apps/details?id=mx.asistcontrol.asistcontrol';
  readonly appModules = ['Checar con geocerca', 'Vacaciones', 'Permisos', 'Home Office', 'Historial', 'Bonos'];
}
