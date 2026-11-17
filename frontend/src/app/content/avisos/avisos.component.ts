import { DatePipe, NgFor, NgIf, NgSwitch, NgSwitchCase } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Announcement, Area, Employee, Office } from '../../models';
import { AuthService } from '../../services/auth.service';
import { Audience, AvisoService } from '../../services/aviso.service';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService } from '../../services/empleado.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

@Component({
  selector: 'app-avisos',
  standalone: true,
  imports: [NgIf, NgFor, NgSwitch, NgSwitchCase, DatePipe, ReactiveFormsModule, PageHeaderComponent, SkeletonComponent],
  templateUrl: './avisos.component.html',
  styleUrl: './avisos.component.css',
})
export class AvisosComponent implements OnInit {
  loading = true;
  sending = false;
  announcements: Announcement[] = [];
  areas: Area[] = [];
  offices: Office[] = [];
  employees: Employee[] = [];

  roles = [
    { value: 'admin', label: 'Administradores' },
    { value: 'manager', label: 'Gerentes' },
    { value: 'employee', label: 'Empleados' },
  ];

  avisoForm: FormGroup;

  constructor(
    private avisoService: AvisoService,
    private organizacionService: OrganizacionService,
    private empleadoService: EmpleadoService,
    private auth: AuthService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.avisoForm = this.emptyForm();
  }

  ngOnInit(): void {
    this.loadAnnouncements();
    if (this.auth.can('organization.manage')) {
      this.organizacionService.areas().subscribe({ next: (areas) => (this.areas = areas) });
      this.organizacionService.offices().subscribe({ next: (offices) => (this.offices = offices) });
    }
    if (this.auth.can('employees.view')) {
      this.empleadoService.active().subscribe({ next: (employees) => (this.employees = employees) });
    }
  }

  get audience(): Audience {
    return this.avisoForm.get('audience_type')!.value;
  }

  loadAnnouncements(): void {
    this.avisoService.sent().subscribe({
      next: (page) => {
        this.announcements = page.data;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  saveAviso(): void {
    if (this.avisoForm.invalid) {
      this.avisoForm.markAllAsTouched();
      return;
    }
    const value = this.avisoForm.value;
    const done = this.dialog.processing();
    this.sending = true;
    this.avisoService
      .send({
        title: value.title,
        body: value.body,
        link_url: value.link_url || null,
        audience_type: value.audience_type,
        audience_ids: value.audience_type === 'all' ? null : value.audience_ids,
        show_on_kiosk: value.show_on_kiosk,
        publish_at: value.publish_at || null,
      })
      .subscribe({
        next: (result) => {
          done();
          this.sending = false;
          this.toast.success(`Llegará a ${result.recipients_count} empleado(s).`, {
            title: 'Aviso enviado',
            icon: 'megaphone-fill',
          });
          this.avisoForm = this.emptyForm();
          this.loadAnnouncements();
        },
        error: (e) => {
          done();
          this.sending = false;
          this.toast.error(errorMessage(e));
          this.showServerErrors(e);
        },
      });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.avisoForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.avisoForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('server')) return control.errors['server'];
    return 'Campo inválido';
  }

  /** Errores 422 de Laravel bajo cada campo ("audience_ids.0" → audience_ids). */
  private showServerErrors(e: unknown): void {
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [key, messages] of Object.entries(errors ?? {})) {
      const control = this.avisoForm.get(key.split('.')[0]);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }

  private emptyForm(): FormGroup {
    const form = this.fb.group({
      title: ['', [Validators.required, Validators.maxLength(150)]],
      body: ['', [Validators.required, Validators.maxLength(5000)]],
      link_url: [''],
      audience_type: ['all' as Audience],
      audience_ids: [[] as (number | string)[]],
      show_on_kiosk: [false],
      publish_at: [''],
    });
    // Al cambiar el tipo de audiencia se limpia lo elegido
    form.get('audience_type')!.valueChanges.subscribe(() => form.get('audience_ids')!.setValue([]));
    return form;
  }
}
