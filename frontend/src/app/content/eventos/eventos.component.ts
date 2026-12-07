import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Area, Employee, Office } from '../../models';
import { AuthService } from '../../services/auth.service';
import { Audience } from '../../services/aviso.service';
import { DialogService } from '../../services/dialog.service';
import { EmpleadoService } from '../../services/empleado.service';
import { CompanyEvent, EventInvitee, EventoService } from '../../services/evento.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { PeriodPickerComponent } from '../shippets/period-picker/period-picker.component';
import { listPresets, Period } from '../../utils/period';
import { periodText, printAs } from '../../utils/print';

/**
 * Eventos y capacitaciones: se invitan igual que los Avisos (toda la empresa,
 * áreas, oficinas, roles o personas) y cada invitado confirma desde la app.
 */
import { SearchOption, SearchSelectComponent } from '../shippets/search-select/search-select.component';
@Component({
  selector: 'app-eventos',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, HelpTipComponent, PaginatorComponent, ReactiveFormsModule, PageHeaderComponent, SkeletonComponent, ModalComponent, SearchSelectComponent, PeriodPickerComponent],
  templateUrl: './eventos.component.html',
})
export class EventosComponent implements OnInit {
  loading = true;
  sending = false;
  isFormOpen = false;
  events: CompanyEvent[] = [];
  /** Por fecha del evento; por omisión, de hace 14 días en adelante (los próximos siempre se ven). */
  presets = listPresets(true);
  period: Period = this.presets[0].period;
  search = '';
  tab: 'upcoming' | 'past' = 'upcoming';
  tabs: { key: 'upcoming' | 'past'; label: string; count: number }[] = [];
  upcoming: CompanyEvent[] = [];
  past: CompanyEvent[] = [];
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
  image: File | null = null;
  roles = [
    { value: 'admin', label: 'Administradores' },
    { value: 'manager', label: 'Gerentes' },
    { value: 'employee', label: 'Empleados' },
  ];
  form: FormGroup;

  /** Evento abierto con su lista de invitados. */
  detail: (CompanyEvent & { invitees: EventInvitee[] }) | null = null;

  constructor(
    private eventos: EventoService,
    private organizacion: OrganizacionService,
    private empleados: EmpleadoService,
    private auth: AuthService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.form = this.emptyForm();
  }

  ngOnInit(): void {
    this.load();
    if (this.auth.can('organization.manage')) {
      this.organizacion.areas().subscribe({ next: (areas) => (this.areas = areas) });
      this.organizacion.offices().subscribe({ next: (offices) => (this.offices = offices) });
    }
    if (this.auth.can('employees.view')) {
      this.empleados.active().subscribe({ next: (employees) => (this.employees = employees) });
    }
  }

  get audience(): Audience {
    return this.form.get('audience_type')!.value;
  }

  get companyName(): string {
    return this.auth.user?.company.name ?? '';
  }

  get periodText(): string {
    return periodText(this.period);
  }

  /** Para imprimir: los del filtro y la búsqueda, del más antiguo al más nuevo. */
  get printEvents(): CompanyEvent[] {
    return [...this.past].reverse().concat(this.upcoming);
  }

  printedAt = new Date();

  /** PDF con todos los eventos del filtro (el navegador lo arma, no el servidor). */
  print(): void {
    this.printedAt = new Date();
    printAs(`Eventos ${this.period.from}${this.period.to ? ' a ' + this.period.to : ''}`);
  }

  changePeriod(period: Period): void {
    this.period = period;
    this.load();
  }

  setSearch(text: string): void {
    this.search = text;
    this.split();
  }

  load(): void {
    this.loading = true;
    this.eventos.list(this.period).subscribe({
      next: (page) => {
        this.events = page.data;
        this.loading = false;
        this.split();
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  onImage(event: Event): void {
    this.image = (event.target as HTMLInputElement).files?.[0] ?? null;
  }

  save(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.value;
    const data = new FormData();
    data.append('title', value.title);
    if (value.description) data.append('description', value.description);
    if (value.location) data.append('location', value.location);
    data.append('starts_at', String(value.starts_at).replace('T', ' '));
    if (value.ends_at) data.append('ends_at', String(value.ends_at).replace('T', ' '));
    data.append('audience_type', value.audience_type);
    if (value.audience_type !== 'all') {
      (value.audience_ids as (number | string)[]).forEach((id) => data.append('audience_ids[]', String(id)));
    }
    if (this.image) data.append('image', this.image);

    const done = this.dialog.processing();
    this.sending = true;
    this.eventos.create(data).subscribe({
      next: (result) => {
        done();
        this.sending = false;
        this.toast.success(`Invitaste a ${result.invitees_count} persona(s). Ya lo ven en la app.`, { title: 'Evento creado' });
        this.form = this.emptyForm();
        this.image = null;
        this.isFormOpen = false;
        this.load();
      },
      error: (e) => {
        done();
        this.sending = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  page = 1;
  perPage = PAGE_SIZES[0];

  get tabEvents(): CompanyEvent[] {
    return this.tab === 'upcoming' ? this.upcoming : this.past;
  }

  get visibleEvents(): CompanyEvent[] {
    return this.tabEvents.slice((this.page - 1) * this.perPage, this.page * this.perPage);
  }

  get lastPage(): number {
    return Math.max(1, Math.ceil(this.tabEvents.length / this.perPage));
  }

  setTab(tab: 'upcoming' | 'past'): void {
    this.tab = tab;
    this.page = 1;
  }

  trackByKey = (_: number, t: { key: string }) => t.key;

  /** Próximos (el más cercano primero) y pasados (el más reciente primero). Termina = fin, o inicio si no hay. */
  private split(): void {
    const now = Date.now();
    const end = (e: CompanyEvent) => new Date(e.ends_at ?? e.starts_at).getTime();
    const start = (e: CompanyEvent) => new Date(e.starts_at).getTime();
    const q = this.search.trim().toLocaleLowerCase();
    const found = q ? this.events.filter((e) => `${e.title} ${e.location ?? ''}`.toLocaleLowerCase().includes(q)) : this.events;
    this.upcoming = found.filter((e) => end(e) >= now).sort((a, b) => start(a) - start(b));
    this.past = found.filter((e) => end(e) < now).sort((a, b) => start(b) - start(a));
    this.tabs = [
      { key: 'upcoming', label: 'Próximos', count: this.upcoming.length },
      { key: 'past', label: 'Pasados', count: this.past.length },
    ];
    if (!this.upcoming.length && this.past.length) this.tab = 'past';
    this.page = 1;
  }

  pending(e: CompanyEvent): number {
    return Math.max(0, e.invitees_count - e.going_count - e.not_going_count);
  }

  pct(value: number, e: CompanyEvent): number {
    return e.invitees_count ? (value / e.invitees_count) * 100 : 0;
  }

  rsvpLabel(e: CompanyEvent): string {
    return `${e.going_count} asistirán, ${e.not_going_count} no pueden, ${this.pending(e)} sin responder`;
  }

  sameDay(e: CompanyEvent): boolean {
    return !!e.ends_at && e.ends_at.slice(0, 10) === e.starts_at.slice(0, 10);
  }

  open(event: CompanyEvent): void {
    this.eventos.show(event.id).subscribe({
      next: (detail) => (this.detail = detail),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  async remove(event: CompanyEvent): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Eliminar "${event.title}"?`,
      text: 'Desaparece de la app de los invitados junto con sus respuestas.',
      confirmText: 'Eliminar',
      variant: 'danger',
    });
    if (!confirmed) return;
    this.eventos.remove(event.id).subscribe({
      next: () => {
        this.detail = null;
        this.load();
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  responseLabel(response: EventInvitee['response']): string {
    return response === 'going' ? 'Asistirá' : response === 'not_going' ? 'No puede asistir' : 'Sin responder';
  }

  isFieldInvalid(field: string): boolean {
    const control = this.form.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  private emptyForm(): FormGroup {
    const form = this.fb.group({
      title: ['', [Validators.required, Validators.maxLength(150)]],
      description: ['', Validators.maxLength(5000)],
      location: ['', Validators.maxLength(200)],
      starts_at: ['', Validators.required],
      ends_at: [''],
      audience_type: ['all' as Audience],
      audience_ids: [[] as (number | string)[]],
    });
    form.get('audience_type')!.valueChanges.subscribe(() => form.get('audience_ids')!.setValue([]));
    return form;
  }
}
