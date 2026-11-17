import { NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { AuthService } from '../services/auth.service';
import { PublicoService } from '../services/publico.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorCode, errorMessage } from '../utils/error-message';

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RouterLink, ThemeToggleComponent, RecaptchaNoticeComponent],
  templateUrl: './login.component.html',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class LoginComponent implements OnInit {
  form: FormGroup;
  loading = false;
  unverified = false;
  resent = false;

  constructor(
    private fb: FormBuilder,
    private auth: AuthService,
    private toast: ToastService,
    private router: Router,
    private route: ActivatedRoute,
    private recaptcha: RecaptchaService,
    private publico: PublicoService,
  ) {
    this.form = this.fb.nonNullable.group({
      email: ['', [Validators.required, Validators.email]],
      password: ['', Validators.required],
    });
  }

  ngOnInit(): void {
    this.recaptcha.preload();
    const query = this.route.snapshot.queryParamMap;

    // Viene de confirmar la cuenta (1 = recién confirmada, active = ya lo estaba)
    if (query.get('verified') === '1') {
      this.toast.success('Inicia sesión para elegir tu plan y empezar.', {
        title: '¡Cuenta confirmada!',
        duration: 7000,
      });
    } else if (query.get('verified') === 'active') {
      this.toast.info('Tu cuenta ya está activa. Inicia sesión.', {
        title: 'Cuenta activa',
        icon: 'patch-check-fill',
        duration: 7000,
      });
    }

    // Venció el enlace de exportación de datos (baja de la empresa)
    if (query.get('export') === 'expired') {
      this.publico.config().subscribe({
        next: (config) => this.showExportExpired(config.support_email),
        error: () => this.showExportExpired('soporte'),
      });
    }
  }

  isFieldInvalid(field: string): boolean {
    const control = this.form.get(field);
    return !!control && control.invalid && control.touched;
  }

  getErrorMessage(field: string): string {
    const control = this.form.get(field);
    if (control?.hasError('required')) return 'Este campo es obligatorio.';
    if (control?.hasError('email')) return 'Escribe un correo válido.';
    return '';
  }

  login(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading = true;
    this.unverified = false;
    const { email, password } = this.form.getRawValue();
    this.auth.login(email, password).subscribe({
      next: (user) => {
        this.loading = false;
        this.toast.success(`Entraste a ${user.company.name}.`, {
          title: `Bienvenido, ${user.name.split(' ')[0]}`,
          icon: 'person-check-fill',
        });
        // Solo se regresa a rutas del panel (evita redirecciones a otros sitios)
        const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl');
        this.router.navigateByUrl(returnUrl && /^\/panel([/?#]|$)/.test(returnUrl) ? returnUrl : '/panel');
      },
      error: (e) => {
        this.loading = false;
        this.unverified = errorCode(e) === 'email_not_verified';
        this.toast.error(errorMessage(e), { title: 'No pudimos iniciar sesión' });
      },
    });
  }

  resend(): void {
    this.auth.resendVerification(this.form.get('email')!.value).subscribe({
      next: () => {
        this.resent = true;
        this.toast.info('Te enviamos un nuevo enlace de confirmación. Revisa tu correo.');
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  private showExportExpired(support: string): void {
    this.toast.warning(
      `El enlace para descargar tus datos venció. Escribe a ${support} para recibir uno nuevo; solo es posible durante los 30 días posteriores a tu solicitud.`,
      { title: 'Enlace vencido', icon: 'clock-history', duration: 0 },
    );
  }
}
