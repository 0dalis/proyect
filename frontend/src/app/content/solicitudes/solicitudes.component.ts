import { DatePipe, NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { EmployeeRequest, VacationBalance } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { PerfilService } from '../../services/perfil.service';
import { SolicitudService } from '../../services/solicitud.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { REQUEST_TYPE_LABELS, STATUS_LABELS } from '../../utils/labels';
import { reviewRequest } from '../../utils/review-request';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { VacationBalanceComponent } from '../shippets/vacation-balance/vacation-balance.component';

@Component({
  selector: 'app-solicitudes',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    DatePipe,
    ReactiveFormsModule,
    PageHeaderComponent,
    ModalComponent,
    SkeletonComponent,
    VacationBalanceComponent,
    PaginatorComponent
  ],
  templateUrl: './solicitudes.component.html',
  styleUrl: './solicitudes.component.css',
})
export class SolicitudesComponent implements OnInit {
  loading = true;
  requests: EmployeeRequest[] = [];
  page = 1;
  lastPage = 1;
  total = 0;
  perPage = PAGE_SIZES[0];
  status = 'pending';
  labels = STATUS_LABELS;
  types: Record<string, string> = REQUEST_TYPE_LABELS;
  typeOptions = Object.keys(REQUEST_TYPE_LABELS);
  tabs = [
    { value: 'pending', label: 'Pendientes' },
    { value: 'approved', label: 'Aprobadas' },
    { value: 'rejected', label: 'Rechazadas' },
    { value: '', label: 'Todas' },
  ];

  isRequestModalOpen = false;
  /** Saldo del propio empleado, para pedir vacaciones sabiendo cuántos días le quedan. */
  vacation: VacationBalance | null = null;
  requestForm: FormGroup;
  /** Comprobante opcional (receta, foto de la avería del metro). */
  attachment: File | null = null;
  attachmentError: string | null = null;

  constructor(
    public auth: AuthService,
    private solicitudService: SolicitudService,
    private perfilService: PerfilService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.requestForm = this.emptyForm();
  }

  ngOnInit(): void {
    this.loadRequests();
  }

  get type(): string {
    return this.requestForm.get('type')!.value;
  }

  /** Igual que en la app: vacaciones y home office no llevan comprobante. */
  get allowsAttachment(): boolean {
    return ['justification', 'late_arrival', 'early_departure', 'leave', 'leave_unpaid'].includes(this.type);
  }

  onAttachment(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    this.attachmentError = null;
    if (file && !/\.(jpe?g|png|pdf)$/i.test(file.name)) {
      this.attachmentError = 'Usa una imagen JPG o PNG, o un PDF.';
    } else if (file && file.size > 5 * 1024 * 1024) {
      this.attachmentError = 'El archivo pesa más de 5 MB.';
    }
    this.attachment = this.attachmentError ? null : file;
    if (this.attachmentError) input.value = '';
  }

  /** Sin página = vuelve a la 1 (al cambiar el filtro o tras aprobar/rechazar/crear). */
  loadRequests(page = 1): void {
    this.loading = true;
    this.solicitudService.list({ status: this.status, page, per_page: this.perPage }).subscribe({
      next: (result) => {
        this.requests = result.data;
        this.page = result.current_page;
        this.lastPage = result.last_page;
        this.total = result.total;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  setStatus(status: string): void {
    this.status = status;
    this.loadRequests();
  }

  openRequestModal(): void {
    this.requestForm = this.emptyForm();
    this.attachment = null;
    this.attachmentError = null;
    this.isRequestModalOpen = true;
    if (this.auth.user?.employee) {
      this.perfilService.summary().subscribe({
        next: (summary) => (this.vacation = summary.vacation ?? null),
        error: () => (this.vacation = null),
      });
    }
  }

  closeRequestModal(): void {
    this.isRequestModalOpen = false;
  }

  saveRequest(): void {
    if (this.requestForm.invalid) {
      this.requestForm.markAllAsTouched();
      return;
    }
    const value = this.requestForm.value;
    const done = this.dialog.processing();
    this.solicitudService
      .create({
        type: value.type,
        starts_on: value.starts_on,
        reason: value.reason,
        ends_on: value.ends_on || null,
        expected_time: value.expected_time || null,
      }, this.allowsAttachment ? this.attachment : null)
      .subscribe({
        next: () => {
          done();
          this.isRequestModalOpen = false;
          this.toast.success('Tu solicitud quedó pendiente de revisión.', {
            title: 'Solicitud enviada',
            icon: 'send-check-fill',
          });
          this.setStatus('pending');
        },
        error: (e) => {
          done();
          this.toast.error(errorMessage(e));
          this.showServerErrors(e);
        },
      });
  }

  async reviewRequest(request: EmployeeRequest, decision: 'approved' | 'rejected'): Promise<void> {
    const deps = { dialog: this.dialog, toast: this.toast, solicitudes: this.solicitudService, isOwner: this.auth.isOwner() };
    if (await reviewRequest(deps, request, decision)) {
      this.loadRequests();
    }
  }

  isFieldInvalid(field: string): boolean {
    const control = this.requestForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.requestForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    if (control.hasError('server')) return control.errors['server'];
    return 'Campo inválido';
  }

  /** Errores 422 de Laravel bajo cada campo. */
  private showServerErrors(e: unknown): void {
    const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
    for (const [key, messages] of Object.entries(errors ?? {})) {
      const control = this.requestForm.get(key);
      control?.setErrors({ server: messages[0] });
      control?.markAsTouched();
    }
  }

  private emptyForm(): FormGroup {
    return this.fb.group({
      type: ['justification', Validators.required],
      starts_on: ['', Validators.required],
      ends_on: [''],
      expected_time: [''],
      reason: ['', [Validators.required, Validators.maxLength(1000)]],
    });
  }
}
