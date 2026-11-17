import { Component } from '@angular/core';

/**
 * Uso: <app-recaptcha-notice></app-recaptcha-notice> al pie de los formularios con reCAPTCHA.
 * Es la leyenda que Google pide mostrar porque la insignia flotante está oculta.
 * Sin inputs ni outputs.
 */
@Component({
  selector: 'app-recaptcha-notice',
  standalone: true,
  templateUrl: './recaptcha-notice.component.html',
  styleUrl: './recaptcha-notice.component.css',
})
export class RecaptchaNoticeComponent {}
