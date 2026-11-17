import { NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { SkeletonComponent } from '../content/shippets/skeleton/skeleton.component';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { AuthService, VerificationResult } from '../services/auth.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from '../utils/error-message';

/**
 * Enlace del correo de confirmación (/verificar-cuenta/:id/:hash?expires&signature).
 * - Cuenta ya activa: al login con aviso.
 * - Enlace vencido: Laravel envía otro y se pide usar el más reciente.
 * - Pendiente: botón "Confirmar mi cuenta" (con reCAPTCHA v3).
 */
@Component({
  selector: 'app-verificar-cuenta',
  standalone: true,
  imports: [NgSwitch, NgSwitchCase, NgSwitchDefault, RouterLink, ThemeToggleComponent, RecaptchaNoticeComponent, SkeletonComponent],
  templateUrl: './verificar-cuenta.component.html',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class VerificarCuentaComponent implements OnInit {
  result: VerificationResult | null = null;
  confirming = false;

  private id = '';
  private hash = '';
  /** La firma de Laravel, tal cual vino en el enlace. */
  private query = '';

  constructor(
    private auth: AuthService,
    private router: Router,
    private route: ActivatedRoute,
    private toast: ToastService,
    private recaptcha: RecaptchaService,
  ) {}

  ngOnInit(): void {
    const snapshot = this.route.snapshot;
    this.id = snapshot.paramMap.get('id') ?? '';
    this.hash = snapshot.paramMap.get('hash') ?? '';
    this.query = new URLSearchParams({
      expires: snapshot.queryParamMap.get('expires') ?? '',
      signature: snapshot.queryParamMap.get('signature') ?? '',
    }).toString();

    this.recaptcha.preload();
    this.loadStatus();
  }

  loadStatus(): void {
    this.auth.verificationStatus(this.id, this.hash, this.query).subscribe({
      next: (result) => this.handle(result),
      error: (e) => (this.result = { status: 'invalid', message: errorMessage(e), email: null }),
    });
  }

  confirm(): void {
    this.confirming = true;
    this.auth.confirmEmail(this.id, this.hash, this.query).subscribe({
      next: (result) => {
        this.confirming = false;
        this.handle(result);
      },
      error: (e) => {
        this.confirming = false;
        this.toast.error(errorMessage(e), { title: 'No pudimos confirmar tu cuenta' });
      },
    });
  }

  private handle(result: VerificationResult): void {
    if (result.status === 'verified') {
      this.router.navigate(['/login'], { queryParams: { verified: '1' } });
    } else if (result.status === 'already_verified') {
      this.router.navigate(['/login'], { queryParams: { verified: 'active' } });
    } else {
      this.result = result;
    }
  }
}
