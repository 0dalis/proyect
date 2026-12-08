import { NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { AccessUser, ActivityLogEntry } from '../../models';
import { ActivityFilters, BitacoraService } from '../../services/bitacora.service';
import { DialogService } from '../../services/dialog.service';
import { ToastService } from '../../services/toast.service';
import { UsuarioService } from '../../services/usuario.service';
import { saveBlob } from '../../utils/download';
import { errorMessage } from '../../utils/error-message';
import { ActivityTimelineComponent } from '../shippets/activity-timeline/activity-timeline.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

type Scope = 'all' | 'general' | 'employees';

/**
 * Bitácora general: cada acción del sistema, quién la hizo y cuándo. Las
 * acciones sobre un empleado (justificaciones, cambios) enlazan a su detalle.
 */
import { SearchOption, SearchSelectComponent } from '../shippets/search-select/search-select.component';
@Component({
  selector: 'app-bitacora',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, PageHeaderComponent, ActivityTimelineComponent, SkeletonComponent, PaginatorComponent, SearchSelectComponent],
  templateUrl: './bitacora.component.html',
  styleUrl: './bitacora.component.css',
})
export class BitacoraComponent implements OnInit {
  loading = true;
  entries: ActivityLogEntry[] = [];
  actions: Record<string, string> = {};
  actionOptions: { value: string; label: string }[] = [];
  users: AccessUser[] = [];

  get userOptions(): SearchOption[] {
    return [{ value: null, label: 'Todos los usuarios' }, ...this.users.map((u) => ({ value: u.id, label: u.name }))];
  }
  page = 1;
  lastPage = 1;
  perPage = PAGE_SIZES[0];
  total = 0;

  scopes: { value: Scope; label: string; icon: string }[] = [
    { value: 'all', label: 'Todo', icon: 'list-ul' },
    { value: 'general', label: 'Generales', icon: 'globe2' },
    { value: 'employees', label: 'Ligadas a empleados', icon: 'person' },
  ];

  filtersForm: FormGroup;

  constructor(
    private bitacoraService: BitacoraService,
    private usuarioService: UsuarioService,
    private toast: ToastService,
    private dialog: DialogService,
    private fb: FormBuilder,
  ) {
    this.filtersForm = this.fb.group({
      from: [new Date(Date.now() - 29 * 86400000).toLocaleDateString('en-CA')],
      to: [new Date().toLocaleDateString('en-CA')],
      scope: ['all' as Scope],
      action: [''],
      user_id: [null as number | null],
      search: [''],
    });
  }

  ngOnInit(): void {
    // Sin permiso para ver usuarios, el filtro queda solo con "Todos"
    this.usuarioService.users().subscribe({
      next: (users) => (this.users = users),
      error: () => undefined,
    });
    this.loadEntries();
    this.filtersForm.get('user_id')!.valueChanges.subscribe(() => this.loadEntries());
    this.filtersForm.get('action')!.valueChanges.subscribe(() => this.loadEntries());
  }

  get filters(): ActivityFilters {
    // getRawValue lee cada control: el valor del grupo aún no se actualiza en valueChanges del hijo
    const { search, ...filters } = this.filtersForm.getRawValue();
    return filters as ActivityFilters;
  }

  /** Buscador tipo DataTables: filtra en el navegador solo la página cargada, sin consultar al servidor. */
  get visibleEntries(): ActivityLogEntry[] {
    const term = (this.filtersForm.get('search')!.value ?? '').trim().toLowerCase();
    if (!term) return this.entries;
    return this.entries.filter((e) =>
      [e.description, e.user_name, e.subject_label].some((v) => v?.toLowerCase().includes(term)),
    );
  }

  loadEntries(page = 1): void {
    this.loading = true;
    this.bitacoraService.list({ ...this.filters, page, per_page: this.perPage }).subscribe({
      next: (result) => {
        this.entries = result.data;
        this.actions = result.actions;
        this.actionOptions = Object.entries(result.actions).map(([value, label]) => ({ value, label }));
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

  setScope(scope: Scope): void {
    this.filtersForm.patchValue({ scope });
    this.loadEntries();
  }

  exportCsv(): void {
    const done = this.dialog.processing();
    this.bitacoraService.download(this.filters).subscribe({
      next: (blob) => {
        done();
        saveBlob(blob, `bitacora-${new Date().toLocaleDateString('en-CA')}.csv`);
        this.toast.success('Incluye los filtros que tienes aplicados.', {
          title: 'Bitácora exportada',
          icon: 'file-earmark-spreadsheet',
        });
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}
