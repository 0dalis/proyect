import { NgIf } from '@angular/common';
import { Component, ElementRef, NgZone, OnInit, ViewChild } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { AuthService } from '../services/auth.service';
import { PublicoService } from '../services/publico.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorCode, errorMessage } from '../utils/error-message';
import { CurrentUser } from '../models';

/** Lo poco que usamos de Google Identity Services (https://accounts.google.com/gsi/client). */
interface GoogleId {
  initialize(options: { client_id: string; callback: (response: { credential: string }) => void; ux_mode?: 'popup' }): void;
  renderButton(parent: HTMLElement, options: Record<string, string | number>): void;
}
declare global {
  interface Window {
    google?: { accounts: { id: GoogleId } };
  }
}

let gsiScript: Promise<GoogleId> | null = null;
/** Carga el script de Google una sola vez. */
function loadGoogleId(): Promise<GoogleId> {
  gsiScript ??= new Promise<GoogleId>((resolve, reject) => {
    const script = document.createElement('script');
    script.src = 'https://accounts.google.com/gsi/client';
    script.async = true;
    script.onload = () => (window.google ? resolve(window.google.accounts.id) : reject());
    script.onerror = () => {
      gsiScript = null;
      reject();
    };
    document.head.appendChild(script);
  });
  return gsiScript;
}

@Component({
  selector: 'app-login',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RouterLink, RecaptchaNoticeComponent],
  templateUrl: './login.component.html',
})
export class LoginComponent implements OnInit {
  showPassword = false;
  form: FormGroup;
  loading = false;
  unverified = false;
  resent = false;
  /** "Continuar con Google": loading = espacio reservado mientras carga; off = sin ID o no cargó. */
  google: 'loading' | 'ready' | 'off' = 'loading';
  @ViewChild('googleButton') googleButton?: ElementRef<HTMLElement>;

  constructor(
    private fb: FormBuilder,
    private auth: AuthService,
    private toast: ToastService,
    private router: Router,
    private route: ActivatedRoute,
    private recaptcha: RecaptchaService,
    private publico: PublicoService,
    private zone: NgZone,
  ) {
    this.form = this.fb.nonNullable.group({
      email: ['', [Validators.required, Validators.email]],
      password: ['', Validators.required],
    });
  }

  ngOnInit(): void {
    this.recaptcha.preload();
    // El script de Google baja en paralelo con la configuración para que el botón aparezca antes
    const script = loadGoogleId();
    script.catch(() => undefined);
    this.publico.config().subscribe({
      next: (config) => (config.google_client_id ? this.setupGoogle(script, config.google_client_id) : (this.google = 'off')),
      error: () => (this.google = 'off'),
    });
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
      next: (user) => this.signedIn(user),
      error: (e) => this.failed(e),
    });
  }

  private setupGoogle(script: Promise<GoogleId>, clientId: string): void {
    script
      .then((google) => {
        google.initialize({
          client_id: clientId,
          ux_mode: 'popup',
          // Google llama fuera de Angular: se regresa a la zona para que la vista se actualice
          callback: ({ credential }) => this.zone.run(() => this.loginWithGoogle(credential)),
        });
        const parent = this.googleButton?.nativeElement;
        if (parent) {
          google.renderButton(parent, { theme: 'outline', size: 'large', shape: 'pill', text: 'continue_with', locale: 'es', width: parent.offsetWidth || 320 });
        }
        this.zone.run(() => (this.google = 'ready'));
      })
      .catch(() => this.zone.run(() => (this.google = 'off'))); // sin internet o bloqueado: queda solo el formulario
  }

  private loginWithGoogle(credential: string): void {
    this.loading = true;
    this.unverified = false;
    this.auth.loginWithGoogle(credential).subscribe({
      next: (user) => this.signedIn(user),
      error: (e) => this.failed(e),
    });
  }

  private signedIn(user: CurrentUser): void {
    this.loading = false;
    this.toast.success(`Entraste a ${user.company.name}.`, {
      title: `Bienvenido, ${user.name.split(' ')[0]}`,
      icon: 'person-check-fill',
    });
    // Solo se regresa a rutas del panel (evita redirecciones a otros sitios)
    const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl');
    this.router.navigateByUrl(returnUrl && /^\/panel([/?#]|$)/.test(returnUrl) ? returnUrl : '/panel');
  }

  private failed(e: unknown): void {
    this.loading = false;
    this.unverified = errorCode(e) === 'email_not_verified';
    this.toast.error(errorMessage(e), { title: 'No pudimos iniciar sesión' });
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
