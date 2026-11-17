import { DatePipe, NgFor, NgIf, NgSwitch, NgSwitchCase } from '@angular/common';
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

/**
 * Eventos y capacitaciones: se invitan igual que los Avisos (toda la empresa,
 * áreas, oficinas, roles o personas) y cada invitado confirma desde la app.
 */
@Component({
  selector: 'app-eventos',
  standalone: true,
  imports: [NgIf, NgFor, NgSwitch, NgSwitchCase, DatePipe, ReactiveFormsModule, PageHeaderComponent, SkeletonComponent, ModalComponent],
  templateUrl: './eventos.component.html',
})
export class EventosComponent implements OnInit {
  loading = true;
  sending = false;
  events: CompanyEvent[] = [];
  areas: Area[] = [];
  offices: Office[] = [];
  employees: Employee[] = [];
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

  load(): void {
    this.eventos.list().subscribe({
      next: (page) => {
        this.events = page.data;
        this.loading = false;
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
        this.load();
      },
      error: (e) => {
        done();
        this.sending = false;
        this.toast.error(errorMessage(e));
      },
    });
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
