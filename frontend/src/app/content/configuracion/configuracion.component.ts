import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { CompanySettings, EmpresaService } from '../../services/empresa.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { ImageUploadComponent } from '../shippets/image-upload/image-upload.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';

/** Configuración de la empresa: nombre, logotipo, acceso web de empleados y módulos. */
/** Índigo de la app móvil cuando la empresa no elige color. */
const DEFAULT_BRAND = '#4F46E5';

@Component({
  selector: 'app-configuracion',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, PageHeaderComponent, ImageUploadComponent],
  templateUrl: './configuracion.component.html',
  styleUrl: './configuracion.component.css',
})
export class ConfiguracionComponent implements OnInit {
  code = '';
  /** Inicial de la marca mientras no hay logotipo. */
  companyInitial = 'A';
  uploadingLogo = false;
  settingsForm: FormGroup;

  constructor(
    public auth: AuthService,
    private fb: FormBuilder,
    private empresaService: EmpresaService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.settingsForm = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      employees_can_use_web: [false],
      payroll_enabled: [false],
      bonuses_enabled: [false],
      // Vacío = los retardos no se convierten en faltas
      lates_per_absence: [null as number | null, [Validators.min(1), Validators.max(20)]],
      deduct_seventh_day: [false],
      brand_color: [DEFAULT_BRAND as string | null],
    });
  }

  ngOnInit(): void {
    const company = this.auth.user?.company;
    if (!company) {
      return;
    }
    this.code = company.code;
    this.companyInitial = (company.name.trim()[0] ?? 'A').toUpperCase();
    this.settingsForm.reset({
      name: company.name,
      employees_can_use_web: company.employees_can_use_web,
      payroll_enabled: company.payroll_enabled,
      bonuses_enabled: company.bonuses_enabled,
      lates_per_absence: company.lates_per_absence ?? null,
      deduct_seventh_day: company.deduct_seventh_day ?? false,
      brand_color: company.brand_color ?? DEFAULT_BRAND,
    });
  }

  uploadLogo(file: File): void {
    this.uploadingLogo = true;
    const done = this.dialog.processing();
    this.empresaService.uploadLogo(file).subscribe({
      next: ({ logo_url }) => {
        done();
        this.uploadingLogo = false;
        this.auth.updateCompany({ logo_url });
        this.toast.success('Ya se ve en la marca del menú lateral.', { title: 'Logotipo actualizado', icon: 'image' });
      },
      error: (e) => {
        done();
        this.uploadingLogo = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo subir el logotipo' });
      },
    });
  }

  removeLogo(): void {
    this.uploadingLogo = true;
    const done = this.dialog.processing();
    this.empresaService.removeLogo().subscribe({
      next: ({ logo_url }) => {
        done();
        this.uploadingLogo = false;
        this.auth.updateCompany({ logo_url });
        this.toast.info('La marca vuelve a mostrar la inicial de tu empresa.', { title: 'Logotipo eliminado', icon: 'image-alt' });
      },
      error: (e) => {
        done();
        this.uploadingLogo = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo quitar el logotipo' });
      },
    });
  }

  async saveSettings(): Promise<void> {
    if (this.settingsForm.invalid) {
      this.settingsForm.markAllAsTouched();
      return;
    }
    const settings: CompanySettings = this.settingsForm.value;
    // El índigo de AsistControl se guarda como null: si cambia el default, la app lo sigue
    settings.brand_color = settings.brand_color?.toUpperCase() === DEFAULT_BRAND ? null : settings.brand_color;
    const company = this.auth.user?.company;
    // Apagar un módulo oculta sus pantallas a todos: se confirma
    const turningOff = [
      company?.payroll_enabled && !settings.payroll_enabled ? 'Sueldos (pre-nómina)' : null,
      company?.bonuses_enabled && !settings.bonuses_enabled ? 'Bonos' : null,
    ].filter(Boolean);
    if (turningOff.length) {
      const confirmed = await this.dialog.confirm({
        title: `¿Desactivar ${turningOff.join(' y ')}?`,
        text: 'Nadie podrá entrar a esas pantallas hasta que lo vuelvas a activar. Los datos no se borran.',
        confirmText: 'Desactivar',
        variant: 'warning',
      });
      if (!confirmed) {
        return;
      }
    }
    const done = this.dialog.processing();
    this.empresaService.updateSettings(settings).subscribe({
      next: () => {
        done();
        this.auth.updateCompany(settings);
        this.toast.success('Los cambios ya aplican para toda la empresa.', { title: 'Configuración guardada', icon: 'gear-fill' });
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
        for (const [field, messages] of Object.entries(errors ?? {})) {
          this.settingsForm.get(field)?.setErrors({ server: messages[0] });
          this.settingsForm.get(field)?.markAsTouched();
        }
      },
    });
  }

  async copyCode(): Promise<void> {
    try {
      await navigator.clipboard.writeText(this.code);
      this.toast.success('Código copiado.', { icon: 'clipboard-check' });
    } catch {
      this.toast.info(`Código de empresa: ${this.code}`);
    }
  }

  isFieldInvalid(field: string): boolean {
    const control = this.settingsForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.settingsForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    return 'Campo inválido';
  }
}
