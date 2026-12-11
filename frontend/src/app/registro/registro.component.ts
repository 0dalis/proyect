import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, EventEmitter, OnInit, Output } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { PasswordRulesComponent, strongPassword } from '../content/shippets/password-rules/password-rules.component';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { AuthService } from '../services/auth.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from '../utils/error-message';

@Component({
  selector: 'app-registro',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RouterLink, RecaptchaNoticeComponent, PasswordRulesComponent],
  templateUrl: './registro.component.html',
})
export class RegistroComponent implements OnInit {
  /** Pide a Acceso deslizar al otro formulario (login ↔ registro) sin recargar. */
  @Output() switchTo = new EventEmitter<void>();
  showPassword = false;
  form: FormGroup;
  loading = false;
  error: string | null = null;
  /** Errores 422 de Laravel por campo. */
  serverErrors: Record<string, string[]> = {};
  sentTo: string | null = null;
  resent = false;

  constructor(
    private fb: FormBuilder,
    private auth: AuthService,
    private toast: ToastService,
    private recaptcha: RecaptchaService,
  ) {
    this.form = this.fb.nonNullable.group({
      company_name: ['', Validators.required],
      name: ['', Validators.required],
      email: ['', [Validators.required, Validators.email]],
      password: ['', [Validators.required, strongPassword]],
      password_confirmation: ['', Validators.required],
      accept_terms: [false, Validators.requiredTrue],
      website: [''], // honeypot
    });
  }

  ngOnInit(): void {
    // El plan se elige después de confirmar el correo, al entrar por primera vez
    this.recaptcha.preload();
  }

  isFieldInvalid(field: string): boolean {
    const control = this.form.get(field);
    return (!!control && control.invalid && control.touched) || !!this.serverErrors[field];
  }

  getErrorMessage(field: string): string {
    const control = this.form.get(field);
    if (control?.hasError('required')) return 'Este campo es obligatorio.';
    if (control?.hasError('email')) return 'Escribe un correo válido.';
    if (control?.hasError('weakPassword')) return 'Aún no cumple los requisitos.';
    return this.serverErrors[field]?.[0] ?? '';
  }

  register(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading = true;
    this.error = null;
    this.serverErrors = {};
    this.auth.register(this.form.getRawValue()).subscribe({
      next: () => {
        this.loading = false;
        this.sentTo = this.form.get('email')!.value;
        this.toast.success('Revisa tu correo para activar la cuenta.', {
          title: 'Cuenta creada',
          icon: 'envelope-check-fill',
        });
      },
      error: (e) => {
        this.loading = false;
        this.error = errorMessage(e);
        this.serverErrors = e instanceof HttpErrorResponse ? (e.error?.errors ?? {}) : {};
        this.toast.error('Revisa los datos marcados en el formulario.', {
          title: 'No pudimos crear la cuenta',
        });
      },
    });
  }

  resend(): void {
    this.auth.resendVerification(this.sentTo!).subscribe({
      next: () => {
        this.resent = true;
        this.toast.info('Te enviamos un nuevo enlace de confirmación.');
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }
}
