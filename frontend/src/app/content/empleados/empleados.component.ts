import { HttpErrorResponse } from '@angular/common/http';
import { map, switchMap } from 'rxjs';
import { DatePipe, NgFor, NgIf, NgClass } from '@angular/common';
import { ChangeDetectorRef, Component, OnInit } from '@angular/core';
import { fetchAllPages, printAs } from '../../utils/print';
import { FormBuilder, FormGroup, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Area, CredentialOrientation, Employee, EmployeeDetail, Office, Shift } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService, ImportResult } from '../../services/empleado.service';
import { ToastService } from '../../services/toast.service';
import { saveBlob } from '../../utils/download';
import { errorMessage } from '../../utils/error-message';
import { APP_STATUS, STATUS_LABELS } from '../../utils/labels';
import {
  CredentialViewerComponent,
  readCredentialOrientation,
  saveCredentialOrientation,
} from '../shippets/credential-viewer/credential-viewer.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { ImportarModalComponent } from './importar-modal/importar-modal.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';

/** El enlace a "Organizar empleados" aparece con más de este número de pendientes. */
const ORGANIZE_THRESHOLD = 2;

/**
 * Lista de empleados. Para ver o editar a alguien se abre su detalle
 * (edición en línea); aquí se dan de alta, uno por uno o con la carga masiva.
 */
@Component({
  selector: 'app-empleados',
  standalone: true,
  imports: [
    DatePipe, NgClass, NgIf,
    NgFor,
    FormsModule,
    ReactiveFormsModule,
    RouterLink,
    PageHeaderComponent,
    ModalComponent,
    SkeletonComponent,
    ImportarModalComponent,
    CredentialViewerComponent,
    PaginatorComponent,
    HelpTipComponent,
  ],
  templateUrl: './empleados.component.html',
  styleUrl: './empleados.component.css',
})
export class EmpleadosComponent implements OnInit {
  labels = STATUS_LABELS;
  appStatus = APP_STATUS;
  organizeThreshold = ORGANIZE_THRESHOLD;
  canManage = false;
  canManagePayroll = false;

  loading = true;
  employees: Employee[] = [];
  /** Activos sin fecha de ingreso: si ya trabajaban antes del sistema, conviene capturarla. */
  withoutHiredOn = 0;
  total = 0;
  /** Importados a los que falta oficina, turno, área o tipo. */
  pendingSetup = 0;
  search = '';
  status = '';
  /** Filtro por área ('' = todas); el backend ya lo soporta */
  areaId: number | '' = '';
  page = 1;
  lastPage = 1;
  perPage = PAGE_SIZES[0];
  private searchTimer?: ReturnType<typeof setTimeout>;

  offices: Office[] = [];
  shifts: Shift[] = [];
  areas: Area[] = [];

  isEmployeeModalOpen = false;
  isImportModalOpen = false;
  saving = false;
  serverErrors: Record<string, string> = {};
  employeeForm: FormGroup;

  /** Credencial abierta desde una fila de la lista. */
  credential: EmployeeDetail | null = null;
  /** Orientación de la impresión masiva, la misma que usa el preview. */
  printOrientation: CredentialOrientation = readCredentialOrientation();
  /** Una impresión a la vez: cada clic manda un trabajo a la cola. */
  isPrintingBadges = false;
  /** PDF ya generado, esperando el clic de "Descargar credenciales". */
  readyBadges: { blob: Blob; count: number } | null = null;

  constructor(
    private fb: FormBuilder,
    public auth: AuthService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
    private router: Router,
    private cdr: ChangeDetectorRef,
  ) {
    this.employeeForm = this.fb.group({
      first_name: ['', Validators.required],
      last_name: ['', Validators.required],
      position: [''],
      office_id: [null, Validators.required],
      shift_id: [null, Validators.required],
      area_id: [null, Validators.required],
      work_mode: ['onsite'],
      employment_type: ['permanent'],
      contract_ends_on: [''],
      hired_on: [''],
      // Con app: se le crea usuario con este correo y él define su PIN al entrar
      app_access: [false],
      email: [''],
      pin: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
      salary: [null],
      salary_period: ['biweekly'],
    });
  }

  get officeShifts(): Shift[] {
    return this.shifts.filter((s) => s.office_id === Number(this.employeeForm.value.office_id));
  }

  ngOnInit(): void {
    this.canManage = this.auth.can('employees.manage');
    this.canManagePayroll = this.auth.can('payroll.manage') && this.auth.moduleEnabled('payroll');
    this.loadEmployees();
    if (this.canManage && this.auth.can('organization.manage')) {
      this.empleadoService.catalogos().subscribe({
        next: (c) => {
          this.offices = c.offices;
          this.shifts = c.shifts;
          this.areas = c.areas;
        },
        error: (e) => this.toast.error(errorMessage(e)),
      });
    }
  }

  /** Filtros actuales, para la lista y para imprimir credenciales de todo el filtro. */
  private get filters() {
    return { search: this.search, status: this.status, area_id: this.areaId };
  }

  /** Filas para imprimir: todas las páginas del filtro (se piden al tocar "Descargar PDF"). */
  printRows: Employee[] = [];
  printing = false;
  printedAt = new Date();

  /** PDF con todo el filtro: el navegador lo arma con "Guardar como PDF", no el servidor. */
  async downloadPdf(): Promise<void> {
    this.printing = true;
    try {
      this.printRows = await fetchAllPages((page, per_page) => this.empleadoService.list({ ...this.filters, page, per_page }));
      this.printedAt = new Date();
      this.cdr.detectChanges(); // la tabla ya en el DOM antes de abrir el diálogo
      printAs('Empleados');
    } catch (e) {
      this.toast.error(e instanceof Error && !(e instanceof HttpErrorResponse) ? e.message : errorMessage(e));
    } finally {
      this.printing = false;
    }
  }

  /** "Activos · Ventas · Búsqueda: ana" para el encabezado de lo impreso. */
  get filtersText(): string {
    const area = this.areas.find((a) => a.id === Number(this.areaId))?.name;
    return [this.status ? this.labels[this.status as keyof typeof this.labels] : 'Todos los estados', area, this.search && `Búsqueda: "${this.search}"`]
      .filter(Boolean)
      .join(' · ');
  }

  /** Sin página = vuelve a la 1 (al cambiar filtros, crear o importar). */
  loadEmployees(page = 1): void {
    this.loading = true;
    this.empleadoService.list({ ...this.filters, page, per_page: this.perPage }).subscribe({
      next: (result) => {
        this.employees = result.data;
        this.total = result.total;
        this.withoutHiredOn = result.without_hired_on ?? 0;
        this.page = result.current_page;
        this.lastPage = result.last_page;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
    if (this.canManage) {
      this.empleadoService.pendingSetup().subscribe({
        next: (pending) => (this.pendingSetup = pending.count),
        error: () => {},
      });
    }
  }

  onSearch(): void {
    clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.loadEmployees(), 300);
  }

  open(employee: Employee): void {
    this.router.navigate(['/panel/empleados', employee.public_id]);
  }

  openEmployeeModal(): void {
    const office = this.offices.find((o) => o.is_default) ?? this.offices[0];
    this.serverErrors = {};
    this.employeeForm.reset({
      office_id: office?.id ?? null,
      shift_id: this.shifts.find((s) => s.office_id === office?.id)?.id ?? null,
      area_id: this.areas[0]?.id ?? null,
      work_mode: 'onsite',
      employment_type: 'permanent',
      contract_ends_on: '',
      hired_on: '',
      app_access: false,
      email: '',
      pin: '',
      salary: null,
      salary_period: 'biweekly',
    });
    this.onAppAccessChange();
    this.isEmployeeModalOpen = true;
  }

  closeEmployeeModal(): void {
    this.isEmployeeModalOpen = false;
  }

  /**
   * Con app basta el correo (el PIN lo crea el empleado en su primer acceso);
   * sin app, el PIN de 6 dígitos es obligatorio para el kiosko.
   */
  onAppAccessChange(): void {
    const email = this.employeeForm.get('email')!;
    const pin = this.employeeForm.get('pin')!;
    if (this.employeeForm.value.app_access) {
      email.setValidators([Validators.required, Validators.email]);
      pin.setValidators([Validators.pattern(/^\d{6}$/)]);
    } else {
      email.setValidators([Validators.email]);
      pin.setValidators([Validators.required, Validators.pattern(/^\d{6}$/)]);
    }
    email.updateValueAndValidity();
    pin.updateValueAndValidity();
  }

  /** Al cambiar de oficina se propone su primer turno. */
  onOfficeChange(): void {
    this.employeeForm.patchValue({ shift_id: this.officeShifts[0]?.id ?? null });
  }

  isFieldInvalid(field: string): boolean {
    const control = this.employeeForm.get(field);
    return !!this.serverErrors[field] || !!(control?.invalid && control.touched);
  }

  getErrorMessage(field: string): string {
    const control = this.employeeForm.get(field);
    if (control?.hasError('required')) return 'Este campo es obligatorio.';
    if (control?.hasError('email')) return 'Escribe un correo válido.';
    if (control?.hasError('pattern')) return 'Deben ser 6 dígitos.';
    return this.serverErrors[field] ?? '';
  }

  saveEmployee(): void {
    if (this.employeeForm.invalid) {
      this.employeeForm.markAllAsTouched();
      return;
    }
    const value = this.employeeForm.getRawValue();
    const email = String(value.email ?? '').trim();
    const payload: Record<string, unknown> = {
      ...value,
      office_id: Number(value.office_id),
      shift_id: Number(value.shift_id),
      area_id: Number(value.area_id),
      email: email || null,
      pin: value.pin || null,
      contract_ends_on: value.employment_type === 'temporary' ? value.contract_ends_on || null : null,
      // Vacío: es nuevo y su ingreso se toma de su primera checada
      hired_on: value.hired_on || null,
    };
    if (!this.canManagePayroll) {
      delete payload['salary'];
      delete payload['salary_period'];
    }
    this.saving = true;
    this.serverErrors = {};
    const done = this.dialog.processing();
    this.empleadoService.create(payload).subscribe({
      next: (employee) => {
        done();
        this.saving = false;
        this.closeEmployeeModal();
        this.toast.success(
          value.app_access
            ? `Le enviamos a ${email} su código de empresa y una contraseña temporal.`
            : 'Ya puedes imprimir su credencial.',
          { title: `${value.first_name} ${value.last_name} registrado`, icon: 'person-check-fill' },
        );
        this.router.navigate(['/panel/empleados', employee.public_id]);
      },
      error: (e) => {
        done();
        this.saving = false;
        this.serverErrors = fieldErrors(e);
        this.toast.error(errorMessage(e));
      },
    });
  }

  onImported(result: ImportResult): void {
    this.isImportModalOpen = false;
    const toOrganize = result.created - result.activated;
    const parts = [
      `Importamos ${result.created} empleados`,
      result.activated ? `${result.activated} ya quedaron activos` : '',
      result.with_app ? `${result.with_app} recibirán su acceso a la app` : '',
      toOrganize ? `a ${toOrganize} falta asignarles oficina, turno, área o tipo` : '',
    ].filter(Boolean);
    this.toast.success(parts.join('; ') + '.', { title: 'Carga masiva lista', icon: 'people' });
    if (result.pending > ORGANIZE_THRESHOLD) {
      this.router.navigate(['/panel/empleados/organizar']);
    } else {
      this.loadEmployees();
    }
  }

  setPrintOrientation(value: CredentialOrientation): void {
    this.printOrientation = value;
    // El PDF listo era de la otra orientación
    this.readyBadges = null;
    saveCredentialOrientation(value);
  }

  printBadges(): void {
    if (this.isPrintingBadges) {
      return;
    }
    // Ya listo: se guarda en este clic (Chrome bloquea descargas que no salen de un clic)
    if (this.readyBadges) {
      saveBlob(this.readyBadges.blob, 'credenciales.pdf');
      this.readyBadges = null;
      return;
    }
    // Se arma en la cola: el panel sigue usable y el botón pasa a "Descargar" al quedar listo
    this.isPrintingBadges = true;
    let notice = 0;
    // Todo el filtro, no solo la página visible
    this.empleadoService
      .list({ ...this.filters, per_page: 1000 })
      .pipe(
        map((all) => all.data.filter((e) => e.status === 'active' && !e.locked_by_plan).map((e) => e.id)),
        switchMap((ids) => this.empleadoService.badges(ids, this.printOrientation)),
        switchMap(({ token, count }) => {
          notice = this.toast.info(`Generando ${count} credenciales… te avisamos cuando estén listas para descargar.`, {
            title: 'Credenciales en proceso',
            icon: 'printer',
            duration: 0,
          });
          return this.empleadoService.badgesWhenReady(token).pipe(map((blob) => ({ blob, count })));
        }),
      )
      .subscribe({
        next: (ready) => {
          this.isPrintingBadges = false;
          this.readyBadges = ready;
          this.toast.dismiss(notice);
          this.toast.success(`${ready.count} credenciales listas. Pulsa "Descargar credenciales".`, { icon: 'printer' });
        },
        error: (e) => {
          this.isPrintingBadges = false;
          this.toast.dismiss(notice);
          this.toast.error(errorMessage(e));
        },
      });
  }

  /** Fila → credencial: se trae el detalle porque trae foto y QR. */
  openCredential(employee: Employee): void {
    const done = this.dialog.processing();
    this.empleadoService.detail(employee.public_id).subscribe({
      next: (detail) => {
        done();
        this.credential = detail;
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}

/** Primer error de cada campo en una respuesta 422 de Laravel. */
function fieldErrors(e: unknown): Record<string, string> {
  const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]> | undefined) : undefined;
  const result: Record<string, string> = {};
  for (const [field, messages] of Object.entries(errors ?? {})) {
    result[field] = messages[0];
  }
  return result;
}
