import { NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { concatMap, of } from 'rxjs';
import { Area, Employee } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { OrganizacionService } from '../../../services/organizacion.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { ModalComponent } from '../../shippets/modal/modal.component';
import { PageHeaderComponent } from '../../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

/** Cards de áreas y su modal (nombre, color y gerentes responsables). */
import { SearchOption, SearchSelectComponent } from '../../shippets/search-select/search-select.component';
@Component({
  selector: 'app-areas',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    ReactiveFormsModule,
    ModalComponent,
    PageHeaderComponent,
    SkeletonComponent,
    SearchSelectComponent
  ],
  templateUrl: './areas.component.html',
  styleUrl: './areas.component.css',
})
export class AreasComponent implements OnInit {
  loading = true;
  areas: Area[] = [];
  employees: Employee[] = [];

  get managerOptions(): SearchOption[] {
    return this.employees.map((e) => ({ value: e.id, label: `${e.first_name} ${e.last_name}`, hint: e.area?.name ?? '' }));
  }

  isAreaModalOpen = false;
  editingId: number | null = null;
  areaForm: FormGroup;

  constructor(
    private fb: FormBuilder,
    private organizacionService: OrganizacionService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.areaForm = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      // Color sugerido para un área nueva: azul de marca. Las áreas ya guardadas conservan el suyo
      color: ['#3b82f6'],
      managerIds: [[] as number[]],
    });
  }

  ngOnInit(): void {
    this.loadAreas();
    this.empleadoService.active().subscribe({
      next: (employees) => (this.employees = employees),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  loadAreas(): void {
    this.organizacionService.areas().subscribe({
      next: (areas) => {
        this.areas = areas;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  openAreaModal(area?: Area): void {
    this.editingId = area?.id ?? null;
    this.areaForm.reset({
      name: area?.name ?? '',
      color: area?.color ?? '#3b82f6',
      managerIds: (area?.managers ?? []).map((m) => m.id),
    });
    this.isAreaModalOpen = true;
  }

  closeAreaModal(): void {
    this.isAreaModalOpen = false;
  }

  /** El backend rechaza si el área aún tiene empleados. */
  async deleteArea(area: Area): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Eliminar "${area.name}"?`,
      text: 'Solo se puede eliminar si no tiene empleados.',
      confirmText: 'Eliminar área',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.organizacionService.deleteArea(area.id).subscribe({
      next: () => {
        done();
        this.toast.success(area.name, { title: 'Área eliminada', icon: 'trash3' });
        this.loadAreas();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  saveArea(): void {
    if (this.areaForm.invalid) {
      this.areaForm.markAllAsTouched();
      return;
    }
    const { name, color, managerIds } = this.areaForm.value;
    const id = this.editingId;
    // Los gerentes solo se asignan a un área que ya existe
    const request = this.organizacionService
      .saveArea({ id, name, color })
      .pipe(
        concatMap((area) =>
          id ? this.organizacionService.syncAreaManagers(id, managerIds) : of(area),
        ),
      );
    const done = this.dialog.processing();
    request.subscribe({
      next: () => {
        done();
        this.isAreaModalOpen = false;
        this.toast.success(name, {
          title: id ? 'Área actualizada' : 'Área creada',
          icon: 'diagram-3',
        });
        this.loadAreas();
      },
      error: (e) => {
        done();
        this.showServerErrors(e);
      },
    });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.areaForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.areaForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength'))
      return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    return 'Campo inválido';
  }

  private showServerErrors(e: unknown): void {
    this.toast.error(errorMessage(e));
    const errors =
      e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [field, messages] of Object.entries(errors ?? {})) {
      const control = this.areaForm.get(field === 'employee_ids' ? 'managerIds' : field);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }
}
