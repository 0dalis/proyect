import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { PerfilService } from '../../../services/perfil.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { ModalComponent } from '../../shippets/modal/modal.component';
import { PasswordRulesComponent, strongPassword } from '../../shippets/password-rules/password-rules.component';

/** Contraseña, PIN de 6 dígitos (si es empleado) y "Cerrar las demás sesiones". */
@Component({
  selector: 'app-perfil-seguridad',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, ModalComponent, PasswordRulesComponent],
  templateUrl: './perfil-seguridad.component.html',
  styleUrl: '../perfil-seccion.css',
})
export class PerfilSeguridadComponent {
  @Input() otherSessions = 0;
  @Output() sessionsClosed = new EventEmitter<void>();

  showPassword = false;
  savingPassword = false;
  savingPin = false;
  closingSessions = false;
  isSessionsModalOpen = false;

  passwordForm: FormGroup;
  pinForm: FormGroup;
  sessionsForm: FormGroup;

  constructor(
    public auth: AuthService,
    private perfilService: PerfilService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.passwordForm = this.fb.group({
      current_password: ['', Validators.required],
      password: ['', [Validators.required, strongPassword]],
      password_confirmation: ['', Validators.required],
    });
    this.pinForm = this.fb.group({
      pin: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
      pin_confirmation: ['', Validators.required],
      current_password: ['', Validators.required],
    });
    this.sessionsForm = this.fb.group({ current_password: ['', Validators.required] });
  }

  canSavePassword(): boolean {
    const v = this.passwordForm.value;
    return this.passwordForm.valid && v.password === v.password_confirmation && !this.savingPassword;
  }

  canSavePin(): boolean {
    const v = this.pinForm.value;
    return this.pinForm.valid && v.pin === v.pin_confirmation && !this.savingPin;
  }

  savePassword(): void {
    if (!this.canSavePassword()) {
      this.passwordForm.markAllAsTouched();
      return;
    }
    const done = this.dialog.processing();
    this.savingPassword = true;
    this.perfilService.updatePassword(this.passwordForm.value).subscribe({
      next: ({ message }) => {
        done();
        this.savingPassword = false;
        this.toast.success(message, { title: 'Contraseña actualizada', icon: 'shield-check' });
        this.passwordForm.reset({ current_password: '', password: '', password_confirmation: '' });
        this.sessionsClosed.emit();
      },
      error: (e) => {
        done();
        this.savingPassword = false;
        this.toast.error(errorMessage(e), { title: 'No se cambió la contraseña' });
        this.showServerErrors(this.passwordForm, e);
      },
    });
  }

  savePin(): void {
    if (!this.canSavePin()) {
      this.pinForm.markAllAsTouched();
      return;
    }
    const done = this.dialog.processing();
    this.savingPin = true;
    this.perfilService.updatePin(this.pinForm.value).subscribe({
      next: ({ message }) => {
        done();
        this.savingPin = false;
        this.toast.success(message, { title: 'PIN actualizado', icon: 'key' });
        this.pinForm.reset({ pin: '', pin_confirmation: '', current_password: '' });
      },
      error: (e) => {
        done();
        this.savingPin = false;
        this.toast.error(errorMessage(e), { title: 'No se cambió el PIN' });
        this.showServerErrors(this.pinForm, e);
      },
    });
  }

  openSessionsModal(): void {
    this.sessionsForm.reset({ current_password: '' });
    this.isSessionsModalOpen = true;
  }

  closeSessionsModal(): void {
    this.isSessionsModalOpen = false;
  }

  closeOtherSessions(): void {
    if (this.sessionsForm.invalid || this.closingSessions) {
      this.sessionsForm.markAllAsTouched();
      return;
    }
    const done = this.dialog.processing();
    this.closingSessions = true;
    this.perfilService.closeOtherSessions(this.sessionsForm.value.current_password).subscribe({
      next: ({ message }) => {
        done();
        this.closingSessions = false;
        this.isSessionsModalOpen = false;
        this.sessionsClosed.emit();
        this.toast.success(message, { title: 'Sesiones cerradas', icon: 'box-arrow-right' });
      },
      error: (e) => {
        done();
        this.closingSessions = false;
        this.toast.error(errorMessage(e), { title: 'No se cerraron las sesiones' });
        this.showServerErrors(this.sessionsForm, e);
      },
    });
  }

  isFieldInvalid(form: FormGroup, field: string): boolean {
    const control = form.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(form: FormGroup, field: string): string {
    const control = form.get(field);
    if (!control?.errors) return '';
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('weakPassword')) return 'Aún no cumple los requisitos.';
    if (control.hasError('minlength')) return `Mínimo ${control.errors['minlength'].requiredLength} caracteres`;
    if (control.hasError('pattern')) return 'Deben ser 6 dígitos';
    if (control.hasError('server')) return control.errors['server'];
    return 'Campo inválido';
  }

  /** Errores 422 de Laravel bajo cada campo. */
  private showServerErrors(form: FormGroup, e: unknown): void {
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [key, messages] of Object.entries(errors ?? {})) {
      const control = form.get(key);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
