import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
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
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { PeriodPickerComponent } from '../shippets/period-picker/period-picker.component';
import { listPresets, Period } from '../../utils/period';
import { periodText, printAs } from '../../utils/print';

import { SearchOption, SearchSelectComponent } from '../shippets/search-select/search-select.component';
@Component({
  selector: 'app-avisos',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, ReactiveFormsModule, PageHeaderComponent, SkeletonComponent, SearchSelectComponent, HelpTipComponent, ModalComponent, PaginatorComponent, PeriodPickerComponent],
  templateUrl: './avisos.component.html',
  styleUrl: './avisos.component.css',
})
export class AvisosComponent implements OnInit {
  loading = true;
  sending = false;
  isFormOpen = false;
  announcements: Announcement[] = [];
  sentThisMonth = 0;
  sentLastMonth = 0;
  /** % de lectura de todos los avisos ya enviados; null si no hay destinatarios. */
  readRate: number | null = null;
  scheduledCount = 0;
  /** Puntos "x,y" de la minigráfica de lectura (viewBox 96x32); vacío con menos de 2 avisos. */
  trendPoints = '';
  page = 1;
  perPage = PAGE_SIZES[0];
  /** Por omisión, los creados en los últimos 14 días. */
  presets = listPresets();
  period: Period = this.presets[0].period;
  search = '';

  /** Del periodo, los que coinciden con lo buscado (título o mensaje). */
  get filteredAnnouncements(): Announcement[] {
    const q = this.search.trim().toLocaleLowerCase();
    return q ? this.announcements.filter((a) => `${a.title} ${a.body}`.toLocaleLowerCase().includes(q)) : this.announcements;
  }

  get pagedAnnouncements(): Announcement[] {
    return this.filteredAnnouncements.slice((this.page - 1) * this.perPage, this.page * this.perPage);
  }

  get lastPage(): number {
    return Math.max(1, Math.ceil(this.filteredAnnouncements.length / this.perPage));
  }
  areas: Area[] = [];
  offices: Office[] = [];
  employees: Employee[] = [];

  /** Opciones del select con búsqueda según a quién va dirigido. */
  get audienceOptions(): SearchOption[] {
    switch (this.audience) {
      case 'areas':
        return this.areas.map((a) => ({ value: a.id, label: a.name }));
      case 'offices':
        return this.offices.map((o) => ({ value: o.id, label: o.name }));
      case 'roles':
        return this.roles.map((r) => ({ value: r.value, label: r.label }));
      case 'employees':
        return this.employees.map((e) => ({ value: e.id, label: `${e.first_name} ${e.last_name}`, hint: e.employee_code }));
      default:
        return [];
    }
  }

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

  get companyName(): string {
    return this.auth.user?.company.name ?? '';
  }

  get periodText(): string {
    return periodText(this.period);
  }

  printedAt = new Date();

  /** PDF con todos los avisos del filtro (el navegador lo arma, no el servidor). */
  print(): void {
    this.printedAt = new Date();
    printAs(`Avisos ${this.period.from}${this.period.to ? ' a ' + this.period.to : ''}`);
  }

  changePeriod(period: Period): void {
    this.period = period;
    this.loadAnnouncements();
  }

  loadAnnouncements(): void {
    this.loading = true;
    this.avisoService.sent(this.period).subscribe({
      next: (page) => {
        this.announcements = page.data;
        this.page = 1;
        this.loading = false;
        this.sentThisMonth = page.stats.sent_this_month;
        this.sentLastMonth = page.stats.sent_last_month;
        this.scheduledCount = page.stats.scheduled;
        this.readRate = page.stats.read_rate;
        const trend = page.stats.read_trend ?? [];
        // 0% abajo y 100% arriba, con 3px de margen para que el trazo no se corte
        this.trendPoints = trend.length < 2 ? '' : trend.map((v, i) => `${((i / (trend.length - 1)) * 92 + 2).toFixed(1)},${(29 - (v / 100) * 26).toFixed(1)}`).join(' ');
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
        kiosk_until: value.show_on_kiosk ? value.kiosk_until : null,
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
          this.isFormOpen = false;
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

  openForm(): void {
    this.isFormOpen = true;
  }

  /** Cerrar conserva lo escrito, por si se cerró sin querer. */
  closeForm(): void {
    this.isFormOpen = false;
  }

  isScheduled(item: Announcement): boolean {
    return !!item.publish_at && new Date(item.publish_at) > new Date();
  }

  /** El kiosko lo muestra hasta su último día, incluido. */
  kioskExpired(item: Announcement): boolean {
    return !!item.kiosk_until && item.kiosk_until < new Date().toLocaleDateString('en-CA');
  }

  /** "Mostrar hasta": desde el día en que se publica y máximo 6 meses (igual que el backend). */
  get kioskMin(): string {
    const today = new Date().toLocaleDateString('en-CA');
    const publish = (this.avisoForm.value.publish_at ?? '').slice(0, 10);
    return publish > today ? publish : today;
  }

  get kioskMax(): string {
    const [y, m, d] = this.kioskMin.split('-').map(Number);
    const max = new Date(y, m - 1 + 6, 1);
    max.setDate(Math.min(d, new Date(max.getFullYear(), max.getMonth() + 1, 0).getDate()));
    return max.toLocaleDateString('en-CA');
  }

  readPercent(item: Announcement): number {
    return item.recipients_count ? Math.round(((item.read_count ?? 0) / item.recipients_count) * 100) : 0;
  }

  /** "Toda la empresa", "Ventas y Almacén", "3 personas"… */
  audienceText(item: Announcement): string {
    const ids = item.audience_ids ?? [];
    const named = (list: { id: number; name: string }[], one: string, many: string) => {
      const names = ids.map((id) => list.find((x) => x.id === Number(id))?.name).filter(Boolean) as string[];
      if (names.length === ids.length && ids.length <= 2) return names.join(' y ');
      return `${ids.length} ${ids.length === 1 ? one : many}`;
    };
    switch (item.audience_type) {
      case 'areas':
        return named(this.areas, 'área', 'áreas');
      case 'offices':
        return named(this.offices, 'oficina', 'oficinas');
      case 'roles':
        return ids.map((id) => this.roles.find((r) => r.value === id)?.label ?? id).join(', ');
      case 'employees':
        return `${ids.length} ${ids.length === 1 ? 'persona' : 'personas'}`;
      default:
        return 'Toda la empresa';
    }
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
      kiosk_until: [''],
      publish_at: [''],
    });
    // "Mostrar hasta" es obligatorio solo si va al kiosko
    form.get('show_on_kiosk')!.valueChanges.subscribe((onKiosk) => {
      const until = form.get('kiosk_until')!;
      until.setValidators(onKiosk ? Validators.required : null);
      until.updateValueAndValidity();
    });
    // Al cambiar el tipo de audiencia se limpia lo elegido
    form.get('audience_type')!.valueChanges.subscribe(() => form.get('audience_ids')!.setValue([]));
    return form;
  }
}
