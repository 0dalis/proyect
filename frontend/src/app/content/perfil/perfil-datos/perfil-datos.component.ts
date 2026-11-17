import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { catchError, of } from 'rxjs';
import { MyProfile, MyProfileUpdate } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { PerfilService } from '../../../services/perfil.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { ImageUploadComponent, initialsOf } from '../../shippets/image-upload/image-upload.component';

/**
 * Foto de la cuenta y datos personales. Si la cuenta es de un empleado, se
 * editan nombre, apellidos y teléfono de su ficha; si no, el nombre completo.
 * Cambiar el correo pide la contraseña actual.
 */
@Component({
  selector: 'app-perfil-datos',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, ImageUploadComponent],
  templateUrl: './perfil-datos.component.html',
  styleUrl: '../perfil-seccion.css',
})
export class PerfilDatosComponent implements OnChanges {
  @Input() profile: MyProfile | null = null;
  @Output() profileChange = new EventEmitter<MyProfile | null>();

  uploading = false;
  saving = false;
  profileForm: FormGroup;

  constructor(
    public auth: AuthService,
    private perfilService: PerfilService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.profileForm = this.fb.group({
      name: [''],
      first_name: [''],
      last_name: [''],
      phone: ['', Validators.maxLength(30)],
      email: ['', [Validators.required, Validators.email, Validators.maxLength(190)]],
      current_password: [''],
    });
  }

  get initials(): string {
    return initialsOf(this.auth.user?.name ?? '');
  }

  ngOnChanges(): void {
    const linked = !!this.profile?.linked_employee;
    // Solo se exigen los campos que se ven
    this.profileForm.get('name')!.setValidators(linked ? null : [Validators.required, Validators.maxLength(120)]);
    this.profileForm.get('first_name')!.setValidators(linked ? [Validators.required, Validators.maxLength(80)] : null);
    this.profileForm.get('last_name')!.setValidators(linked ? [Validators.required, Validators.maxLength(80)] : null);
    this.resetForm();
  }

  resetForm(): void {
    const p = this.profile;
    this.profileForm.reset({
      name: p?.name ?? this.auth.user?.name ?? '',
      first_name: p?.first_name ?? '',
      last_name: p?.last_name ?? '',
      phone: p?.phone ?? '',
      email: p?.email ?? this.auth.user?.email ?? '',
      current_password: '',
    });
  }

  /** El correo es su usuario: si cambia, se pide la contraseña. */
  emailChanged(): boolean {
    const current = this.profile?.email ?? this.auth.user?.email ?? '';
    return String(this.profileForm.value.email ?? '').trim().toLowerCase() !== current.toLowerCase();
  }

  dirty(): boolean {
    const p = this.profile;
    if (!p) return false;
    if (this.emailChanged()) return true;
    const v = this.profileForm.value;
    return p.linked_employee
      ? v.first_name.trim() !== (p.first_name ?? '') ||
          v.last_name.trim() !== (p.last_name ?? '') ||
          v.phone.trim() !== (p.phone ?? '')
      : v.name.trim() !== p.name;
  }

  canSave(): boolean {
    if (!this.profile || !this.dirty() || this.saving || this.profileForm.invalid) return false;
    return !(this.emailChanged() && !this.profileForm.value.current_password);
  }

  saveProfile(): void {
    const p = this.profile;
    if (!p) return;
    if (this.profileForm.invalid) {
      this.profileForm.markAllAsTouched();
      return;
    }
    if (!this.canSave()) return;

    const v = this.profileForm.value;
    const data: MyProfileUpdate = p.linked_employee
      ? {
          first_name: v.first_name.trim(),
          last_name: v.last_name.trim(),
          phone: v.phone.trim() || null,
          email: v.email.trim(),
        }
      : { name: v.name.trim(), email: v.email.trim() };
    if (this.emailChanged()) {
      data.current_password = v.current_password;
    }

    const done = this.dialog.processing();
    this.saving = true;
    this.perfilService.updateProfile(data).subscribe({
      next: ({ message, user }) => {
        this.auth.replaceUser(user);
        // Recarga el perfil para ver lo que quedó guardado
        this.perfilService
          .profile()
          .pipe(catchError(() => of(null)))
          .subscribe((profile) => {
            done();
            this.saving = false;
            this.profile = profile;
            this.profileChange.emit(profile);
            this.ngOnChanges();
            this.toast.success(message, { title: 'Perfil guardado', icon: 'person-check' });
          });
      },
      error: (e) => {
        done();
        this.saving = false;
        this.toast.error(errorMessage(e), { title: 'No se guardó tu perfil' });
        this.showServerErrors(e);
      },
    });
  }

  uploadAvatar(file: File): void {
    const done = this.dialog.processing();
    this.uploading = true;
    this.perfilService.uploadAvatar(file).subscribe({
      next: ({ user }) => {
        done();
        this.uploading = false;
        this.auth.updateAvatar(user.avatar_url);
        this.toast.success('Se ve en la barra superior, junto a tu nombre.', {
          title: 'Foto actualizada',
          icon: 'person-bounding-box',
        });
      },
      error: (e) => {
        done();
        this.uploading = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo subir la foto' });
      },
    });
  }

  removeAvatar(): void {
    const done = this.dialog.processing();
    this.uploading = true;
    this.perfilService.removeAvatar().subscribe({
      next: ({ user }) => {
        done();
        this.uploading = false;
        this.auth.updateAvatar(user.avatar_url);
        this.toast.info('Volviste a tus iniciales.', { title: 'Foto eliminada', icon: 'person-x' });
      },
      error: (e) => {
        done();
        this.uploading = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo quitar la foto' });
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.profileForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.profileForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('email')) return 'Email inválido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('server')) return control.errors['server'];
    return 'Campo inválido';
  }

  /** Errores 422 de Laravel bajo cada campo. */
  private showServerErrors(e: unknown): void {
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [key, messages] of Object.entries(errors ?? {})) {
      const control = this.profileForm.get(key);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
