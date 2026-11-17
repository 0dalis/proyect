import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, Input } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { RecaptchaNoticeComponent } from '../../content/shippets/recaptcha-notice/recaptcha-notice.component';
import { PublicoService } from '../../services/publico.service';
import { RecaptchaService } from '../../services/recaptcha.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { RevealDirective } from '../reveal.directive';

const EMPTY = { name: '', phone: '', email: '', company: '', message: '', website: '' };

/** "¿Tienes dudas?": formulario de contacto (reCAPTCHA + campo trampa) y WhatsApp. */
@Component({
  selector: 'app-landing-contact',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, RecaptchaNoticeComponent, RevealDirective],
  templateUrl: './landing-contact.component.html',
})
export class LandingContactComponent {
  /** El cálculo de la sección de precios viaja con el mensaje. */
  @Input() employees = 20;
  @Input() offices = 1;
  @Input() whatsappUrl: string | null = null;
  @Input() supportEmail: string | null = null;

  form: FormGroup;
  sending = false;
  sent: string | null = null;
  contactError: string | null = null;
  serverErrors: Record<string, string[]> = {};

  constructor(
    private fb: FormBuilder,
    private publico: PublicoService,
    private recaptcha: RecaptchaService,
    private toast: ToastService,
  ) {
    this.form = this.fb.nonNullable.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      phone: ['', [Validators.required, Validators.maxLength(30)]],
      email: ['', Validators.email],
      company: ['', Validators.maxLength(160)],
      message: ['', Validators.maxLength(2000)],
      // Trampa para bots: oculta para las personas
      website: [''],
    });
  }

  /** "¿Necesitas más?" → deja el mensaje escrito (si estaba vacío). */
  prefill(message: string): void {
    this.sent = null;
    if (!this.form.get('message')!.value) {
      this.form.patchValue({ message });
    }
  }

  /** reCAPTCHA se carga hasta que alguien empieza a escribir, no con la página. */
  preloadRecaptcha(): void {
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
    if (control?.hasError('maxlength')) return 'Es demasiado largo.';
    return this.serverErrors[field]?.[0] ?? '';
  }

  sendContact(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.sending = true;
    this.contactError = null;
    this.serverErrors = {};
    this.publico.contact({ ...this.form.getRawValue(), employees: this.employees, offices: this.offices }).subscribe({
      next: ({ message }) => {
        this.sending = false;
        this.sent = message;
        this.form.reset(EMPTY);
      },
      error: (e) => {
        this.sending = false;
        this.contactError = errorMessage(e);
        this.serverErrors = e instanceof HttpErrorResponse ? (e.error?.errors ?? {}) : {};
        this.toast.error(this.contactError);
      },
    });
  }
}
