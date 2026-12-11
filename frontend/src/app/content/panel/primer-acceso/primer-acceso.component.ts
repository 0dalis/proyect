import { HttpErrorResponse } from '@angular/common/http';
import { NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { AbstractControl, FormBuilder, FormGroup, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { PasswordRulesComponent, strongPassword } from '../../shippets/password-rules/password-rules.component';

/** La confirmación debe ser igual al campo original. */
function matches(field: string, confirmation: string) {
  return (group: AbstractControl): ValidationErrors | null => {
    const confirm = group.get(confirmation);
    if (confirm?.value && confirm.value !== group.get(field)?.value) {
      confirm.setErrors({ ...confirm.errors, mismatch: true });
    } else if (confirm?.hasError('mismatch')) {
      const { mismatch, ...rest } = confirm.errors ?? {};
      confirm.setErrors(Object.keys(rest).length ? rest : null);
    }
    return null;
  };
}

/**
 * Primer acceso con la contraseña temporal del correo: el usuario elige su
 * contraseña y, si es empleado, su PIN de 6 dígitos (el mismo del kiosko).
 * No se puede cerrar: hasta terminar, Laravel solo acepta esta ruta.
 */
@Component({
  selector: 'app-primer-acceso',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, PasswordRulesComponent],
  templateUrl: './primer-acceso.component.html',
  styleUrl: './primer-acceso.component.css',
})
export class PrimerAccesoComponent implements OnInit {
  showPassword = false;
  form!: FormGroup;
  saving = false;
  serverErrors: Record<string, string> = {};

  constructor(
    private fb: FormBuilder,
    public auth: AuthService,
    private dialog: DialogService,
    private router: Router,
    private toast: ToastService,
  ) {}

  get firstName(): string {
    return this.auth.user?.name.split(' ')[0] ?? '';
  }

  get needsPin(): boolean {
    return !!this.auth.user?.employee;
  }

  ngOnInit(): void {
    const pinValidators = this.needsPin ? [Validators.required, Validators.pattern(/^\d{6}$/)] : [];
    this.form = this.fb.group(
      {
        password: ['', [Validators.required, strongPassword]],
        password_confirmation: ['', Validators.required],
        pin: ['', pinValidators],
        pin_confirmation: ['', this.needsPin ? [Validators.required] : []],
      },
      { validators: [matches('password', 'password_confirmation'), matches('pin', 'pin_confirmation')] },
    );
  }

  isFieldInvalid(field: string): boolean {
    const control = this.form.get(field);
    return (!!control && control.invalid && (control.dirty || control.touched)) || !!this.serverErrors[field];
  }

  getErrorMessage(field: string): string {
    if (this.serverErrors[field]) {
      return this.serverErrors[field];
    }
    const errors = this.form.get(field)?.errors;
    if (!errors) return '';
    if (errors['required']) return 'Este campo es obligatorio.';
    if (errors['weakPassword']) return 'Aún no cumple los requisitos.';
    if (errors['pattern']) return 'Deben ser 6 dígitos.';
    if (errors['mismatch']) return 'No coincide.';
    return '';
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.value;
    this.saving = true;
    this.serverErrors = {};
    const done = this.dialog.processing();
    this.auth
      .firstAccess({
        password: value.password,
        password_confirmation: value.password_confirmation,
        pin: this.needsPin ? value.pin : null,
        pin_confirmation: this.needsPin ? value.pin_confirmation : null,
      })
      .subscribe({
        next: ({ message }) => {
          done();
          this.saving = false;
          this.toast.success(message, { title: 'Cuenta lista', icon: 'shield-check' });
          this.router.navigate(['/panel']);
        },
        error: (e) => {
          done();
          this.saving = false;
          this.serverErrors = this.fieldErrors(e);
          this.toast.error(errorMessage(e), { title: 'No se guardó' });
        },
      });
  }

  logout(): void {
    const go = () => this.router.navigate(['/login']);
    this.auth.logout().subscribe({ next: go, error: go });
  }

  private fieldErrors(error: unknown): Record<string, string> {
    const errors = error instanceof HttpErrorResponse ? (error.error?.errors as Record<string, string[]>) : null;
    return errors ? Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]])) : {};
  }
}
