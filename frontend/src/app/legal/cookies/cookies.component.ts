import { Component } from '@angular/core';
import { CookieConsentService } from '../../services/cookie-consent.service';
import { LEGAL } from '../../utils/legal';

@Component({
  selector: 'app-cookies',
  standalone: true,
  templateUrl: './cookies.component.html',
})
export class CookiesComponent {
  legal = LEGAL;

  constructor(public consent: CookieConsentService) {}
}
