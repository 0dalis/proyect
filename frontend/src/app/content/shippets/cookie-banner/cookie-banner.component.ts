import { NgIf } from '@angular/common';
import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { CookieConsentService } from '../../../services/cookie-consent.service';

/**
 * Uso: <app-cookie-banner></app-cookie-banner> UNA sola vez, en app.component.html.
 * Aviso de cookies; se oculta al elegir y se recuerda (CookieConsentService).
 * Sin inputs ni outputs.
 */
@Component({
  selector: 'app-cookie-banner',
  standalone: true,
  imports: [NgIf, RouterLink],
  templateUrl: './cookie-banner.component.html',
  styleUrl: './cookie-banner.component.css',
})
export class CookieBannerComponent {
  constructor(public consent: CookieConsentService) {}
}
