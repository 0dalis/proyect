import { NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { AbstractControl, FormBuilder, FormGroup, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { PasswordRulesComponent, strongPassword } from '../content/shippets/password-rules/password-rules.component';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { AuthService } from '../services/auth.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from '../utils/error-message';

/** Las dos contraseñas deben coincidir. */
function sameAsPassword(group: AbstractControl): ValidationErrors | null {
  return group.get('password')?.value === group.get('password_confirmation')?.value ? null : { mismatch: true };
}

/** Enlace del correo "Restablece tu contraseña" (/restablecer-contrasena?token&email). */
@Component({
  selector: 'app-restablecer-contrasena',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RouterLink, ThemeToggleComponent, RecaptchaNoticeComponent, PasswordRulesComponent],
  templateUrl: './restablecer-contrasena.component.html',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class RestablecerContrasenaComponent implements OnInit {
  showPassword = false;
  form: FormGroup;
  token = '';
  email = '';
  saving = false;
  error: string | null = null;

  constructor(
    private fb: FormBuilder,
    private auth: AuthService,
    private toast: ToastService,
    private router: Router,
    private route: ActivatedRoute,
    private recaptcha: RecaptchaService,
  ) {
    this.form = this.fb.nonNullable.group(
      {
        // Mínimo 8 caracteres, con letras y números
        password: ['', [Validators.required, strongPassword]],
        password_confirmation: ['', Validators.required],
      },
      { validators: sameAsPassword },
    );
  }

  ngOnInit(): void {
    const query = this.route.snapshot.queryParamMap;
    this.token = query.get('token') ?? '';
    this.email = query.get('email') ?? '';
    this.recaptcha.preload();
  }

  isFieldInvalid(field: string): boolean {
    const control = this.form.get(field);
    if (field === 'password_confirmation' && control?.touched && this.form.hasError('mismatch')) {
      return true;
    }
    return !!control && control.invalid && control.touched;
  }

  getErrorMessage(field: string): string {
    const control = this.form.get(field);
    if (control?.hasError('required')) return 'Este campo es obligatorio.';
    if (control?.hasError('weakPassword')) return 'Aún no cumple los requisitos.';
    if (field === 'password_confirmation' && this.form.hasError('mismatch')) return 'Las contraseñas no coinciden.';
    return '';
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving = true;
    this.error = null;
    this.auth.resetPassword({ token: this.token, email: this.email, ...this.form.getRawValue() }).subscribe({
      next: ({ message }) => {
        this.saving = false;
        this.toast.success(message, { title: 'Contraseña actualizada', icon: 'shield-check' });
        this.router.navigate(['/login']);
      },
      error: (e) => {
        this.saving = false;
        this.error = errorMessage(e);
      },
    });
  }
}
