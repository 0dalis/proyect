import { NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Office } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { MEXICO_TIMEZONES } from '../../utils/tz-date.pipe';
import { GeofenceMapComponent } from '../shippets/geofence-map/geofence-map.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

/** Oficinas de la empresa con su geocerca (para checar desde la app) y zona horaria. */
@Component({
  selector: 'app-oficinas',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, GeofenceMapComponent, ModalComponent, PageHeaderComponent, SkeletonComponent],
  templateUrl: './oficinas.component.html',
  styleUrl: './oficinas.component.css',
})
export class OficinasComponent implements OnInit {
  loading = true;
  offices: Office[] = [];
  timezones = MEXICO_TIMEZONES;

  isOfficeModalOpen = false;
  editingId: number | null = null;
  officeForm: FormGroup;

  constructor(
    public auth: AuthService,
    private fb: FormBuilder,
    private organizacionService: OrganizacionService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.officeForm = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      address: [''],
      latitude: [null as number | null],
      longitude: [null as number | null],
      geofence_radius: [50, [Validators.required, Validators.min(10), Validators.max(100)]],
      timezone: ['America/Mexico_City', Validators.required],
    });
  }

  ngOnInit(): void {
    this.loadOffices();
  }

  loadOffices(): void {
    this.organizacionService.offices().subscribe({
      next: (offices) => {
        this.offices = offices;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  openOfficeModal(office?: Office): void {
    this.editingId = office?.id ?? null;
    this.officeForm.reset({
      name: office?.name ?? '',
      address: office?.address ?? '',
      latitude: office?.latitude ?? null,
      longitude: office?.longitude ?? null,
      geofence_radius: office?.geofence_radius ?? 50,
      timezone: office?.timezone ?? this.auth.user?.company.timezone ?? 'America/Mexico_City',
    });
    this.isOfficeModalOpen = true;
  }

  closeOfficeModal(): void {
    this.isOfficeModalOpen = false;
  }

  setLocation(location: { latitude: number; longitude: number }): void {
    this.officeForm.patchValue(location);
  }

  useMyLocation(): void {
    navigator.geolocation?.getCurrentPosition(
      (position) => this.setLocation({ latitude: position.coords.latitude, longitude: position.coords.longitude }),
      () => this.toast.error('No se pudo obtener tu ubicación. Revisa los permisos del navegador.'),
    );
  }

  /** La zona guardada puede no estar en la lista (empresas antiguas): se agrega al select. */
  isKnownZone(zone: string): boolean {
    return this.timezones.some((z) => z.value === zone);
  }

  saveOffice(): void {
    if (this.officeForm.invalid) {
      this.officeForm.markAllAsTouched();
      return;
    }
    const payload = {
      ...this.officeForm.value,
      id: this.editingId ?? undefined,
      geofence_radius: Number(this.officeForm.value.geofence_radius),
    };
    const done = this.dialog.processing();
    this.organizacionService.saveOffice(payload).subscribe({
      next: () => {
        done();
        this.isOfficeModalOpen = false;
        this.toast.success(`${payload.name} · radio de ${payload.geofence_radius} m`, {
          title: this.editingId ? 'Oficina actualizada' : 'Oficina creada',
          icon: 'geo-alt-fill',
        });
        this.loadOffices();
      },
      error: (e) => {
        done();
        this.showServerErrors(e);
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.officeForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.officeForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('min')) return `El valor mínimo es ${control.errors['min'].min}`;
    if (control.hasError('max')) return `El valor máximo es ${control.errors['max'].max}`;
    return 'Campo inválido';
  }

  private showServerErrors(e: unknown): void {
    this.toast.error(errorMessage(e));
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [field, messages] of Object.entries(errors ?? {})) {
      const control = this.officeForm.get(field);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
