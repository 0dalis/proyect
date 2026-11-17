import { NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { RecaptchaNoticeComponent } from '../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { AuthService } from '../services/auth.service';
import { RecaptchaService } from '../services/recaptcha.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from '../utils/error-message';

/** Olvidé mi contraseña: pide el correo y envía el enlace (60 minutos). */
@Component({
  selector: 'app-olvide-contrasena',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RouterLink, ThemeToggleComponent, RecaptchaNoticeComponent],
  templateUrl: './olvide-contrasena.component.html',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class OlvideContrasenaComponent implements OnInit {
  form: FormGroup;
  sending = false;
  sent = false;

  constructor(
    private fb: FormBuilder,
    private auth: AuthService,
    private toast: ToastService,
    private route: ActivatedRoute,
    private recaptcha: RecaptchaService,
  ) {
    this.form = this.fb.nonNullable.group({
      email: ['', [Validators.required, Validators.email]],
    });
  }

  ngOnInit(): void {
    // Llega desde "Pedir un enlace nuevo" con el correo ya escrito
    const email = this.route.snapshot.queryParamMap.get('email');
    if (email) {
      this.form.patchValue({ email });
    }
    this.recaptcha.preload();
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

  get address(): string {
    return this.form.get('email')!.value.trim();
  }

  send(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.sending = true;
    this.auth.forgotPassword(this.address).subscribe({
      next: () => {
        this.sending = false;
        this.sent = true;
      },
      error: (e) => {
        this.sending = false;
        this.toast.error(errorMessage(e), { title: 'No pudimos enviar el enlace' });
      },
    });
  }
}
