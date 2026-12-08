import { NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { CompanySettings, EmpresaService } from '../../services/empresa.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { ImageUploadComponent } from '../shippets/image-upload/image-upload.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';

/** Configuración de la empresa: nombre, logotipo, acceso web de empleados y módulos. */
/** Índigo de la app móvil cuando la empresa no elige color. */
const DEFAULT_BRAND = '#1E6EF4';

import { EliminarEmpresaComponent } from './eliminar-empresa/eliminar-empresa.component';
@Component({
  selector: 'app-configuracion',
  standalone: true,
  imports: [NgIf, ReactiveFormsModule, PageHeaderComponent, HelpTipComponent, ImageUploadComponent, EliminarEmpresaComponent],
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
      employee_code_prefix: ['', [Validators.required, Validators.pattern(/^[A-Za-z]{2,6}$/)]],
      employees_can_use_web: [false],
      // Vacío = los retardos no se convierten en faltas
      deduct_seventh_day: [false],
      attendance_goal: [90, [Validators.required, Validators.min(50), Validators.max(100)]],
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
      employee_code_prefix: company.employee_code_prefix,
      employees_can_use_web: company.employees_can_use_web,
      deduct_seventh_day: company.deduct_seventh_day ?? false,
      attendance_goal: company.attendance_goal ?? 90,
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
    settings.employee_code_prefix = settings.employee_code_prefix.toUpperCase();
    const oldPrefix = this.auth.user?.company.employee_code_prefix;
    if (
      settings.employee_code_prefix !== oldPrefix &&
      !(await this.dialog.confirm({
        title: `¿Cambiar ${oldPrefix}- por ${settings.employee_code_prefix}-?`,
        text: `Todos los códigos cambian de letras y conservan su número (${oldPrefix}-0005 pasa a ${settings.employee_code_prefix}-0005). En el kiosko se sigue tecleando el mismo número y los QR impresos siguen funcionando; reimprime las credenciales cuando quieras que muestren las letras nuevas.`,
        confirmText: 'Cambiar letras',
      }))
    ) {
      return;
    }
    // El índigo de AsistControl se guarda como null: si cambia el default, la app lo sigue
    settings.brand_color = settings.brand_color?.toUpperCase() === DEFAULT_BRAND ? null : settings.brand_color;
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
    if (control.hasError('min') || control.hasError('max')) return 'Escribe un valor entre 50 y 100.';
    if (control.hasError('pattern')) return 'Usa de 2 a 6 letras, sin números ni acentos.';
    return 'Campo inválido';
  }
}
