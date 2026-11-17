import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component } from '@angular/core';
import { AbstractControl, FormBuilder, FormGroup, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../../services/auth.service';
import { BillingService } from '../../../services/billing.service';
import { DialogService } from '../../../services/dialog.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { ModalComponent } from '../../shippets/modal/modal.component';

/** Igual que Laravel: sin distinguir mayúsculas ni espacios repetidos. */
const normalize = (value: string) => value.trim().replace(/\s+/g, ' ').toLowerCase();

/** "Eliminar perfil de empresa de AsistControl" (solo el dueño). */
@Component({
  selector: 'app-perfil-empresa',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, ModalComponent],
  templateUrl: './perfil-empresa.component.html',
  styleUrl: '../perfil-seccion.css',
})
export class PerfilEmpresaComponent {
  isDeleteModalOpen = false;
  deleting = false;
  deletionForm: FormGroup;

  constructor(
    public auth: AuthService,
    private billing: BillingService,
    private toast: ToastService,
    private dialog: DialogService,
    private router: Router,
    private fb: FormBuilder,
  ) {
    this.deletionForm = this.fb.group({
      reason: ['', [Validators.required, Validators.minLength(20), Validators.maxLength(2000)]],
      confirmation: ['', [Validators.required, (control: AbstractControl) => this.phraseValidator(control)]],
      password: ['', Validators.required],
    });
  }

  get phrase(): string {
    return `eliminar datos de ${this.auth.user?.company.name ?? ''}`;
  }

  openDeleteModal(): void {
    this.deletionForm.reset({ reason: '', confirmation: '', password: '' });
    this.isDeleteModalOpen = true;
  }

  closeDeleteModal(): void {
    this.isDeleteModalOpen = false;
  }

  deleteCompany(): void {
    if (this.deletionForm.invalid || this.deleting) {
      this.deletionForm.markAllAsTouched();
      return;
    }
    const done = this.dialog.processing();
    this.deleting = true;
    this.billing.deleteCompany(this.deletionForm.value).subscribe({
      next: ({ message }) => {
        done();
        this.deleting = false;
        this.isDeleteModalOpen = false;
        this.auth.clear();
        this.toast.info(message, { title: 'Solicitud recibida', icon: 'envelope-check', duration: 0 });
        this.router.navigate(['/login']);
      },
      error: (e) => {
        done();
        this.deleting = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo solicitar la eliminación' });
        this.showServerErrors(e);
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.deletionForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.deletionForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('minlength')) return `Mínimo ${control.errors['minlength'].requiredLength} caracteres`;
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('phrase')) return 'La frase no coincide';
    if (control.hasError('server')) return control.errors['server'];
    return 'Campo inválido';
  }

  private phraseValidator(control: AbstractControl): ValidationErrors | null {
    return control.value && normalize(control.value) !== normalize(this.phrase) ? { phrase: true } : null;
  }

  /** Errores 422 de Laravel bajo cada campo. */
  private showServerErrors(e: unknown): void {
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [key, messages] of Object.entries(errors ?? {})) {
      const control = this.deletionForm.get(key);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
