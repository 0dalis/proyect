import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, OnInit, Output } from '@angular/core';
import { Device } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { UsuarioService } from '../../../services/usuario.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { PAGE_SIZES, PaginatorComponent } from '../../shippets/paginator/paginator.component';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

type Filter = 'session' | 'closed' | 'blocked' | 'all';

/** Igual que openAppSession en el backend. */
const MAX_DEVICES = 2;

/** Celulares registrados: cada empleado checa desde uno solo, que se autoriza o revoca aquí. */
@Component({
  selector: 'app-dispositivos',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, SkeletonComponent, HelpTipComponent, PaginatorComponent],
  templateUrl: './dispositivos.component.html',
  styleUrl: './dispositivos.component.css',
})
export class DispositivosComponent implements OnInit {
  loading = true;
  devices: Device[] = [];
  /** Avisa al contenedor para su resumen. */
  @Output() loaded = new EventEmitter<Device[]>();

  filter: Filter = 'all';
  filters: { value: Filter; label: string }[] = [
    { value: 'all', label: 'Todos' },
    { value: 'session', label: 'Con sesión' },
    { value: 'closed', label: 'Sesión cerrada' },
    { value: 'blocked', label: 'Bloqueados' },
  ];
  counts: Record<Filter, number> = { session: 0, closed: 0, blocked: 0, all: 0 };
  maxDevices = MAX_DEVICES;
  /** Celulares con sesión por empleado, para el "N de 2". */
  private sessionsByEmployee = new Map<number, number>();
  filtered: Device[] = [];
  paged: Device[] = [];
  page = 1;
  perPage = PAGE_SIZES[1];
  lastPage = 1;

  trackById = (_: number, device: Device) => device.id;
  trackByValue = (_: number, item: { value: string }) => item.value;

  constructor(
    private usuarioService: UsuarioService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.loadDevices();
  }

  loadDevices(): void {
    this.usuarioService.devices().subscribe({
      next: (devices) => {
        this.devices = devices;
        this.loading = false;
        this.counts = {
          session: devices.filter((d) => this.matches(d, 'session')).length,
          closed: devices.filter((d) => this.matches(d, 'closed')).length,
          blocked: devices.filter((d) => this.matches(d, 'blocked')).length,
          all: devices.length,
        };
        this.sessionsByEmployee = new Map();
        for (const d of devices.filter((d) => d.has_session)) {
          this.sessionsByEmployee.set(d.employee_id, (this.sessionsByEmployee.get(d.employee_id) ?? 0) + 1);
        }
        this.applyFilter(false);
        this.loaded.emit(devices);
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  /** resetPage=false al recargar tras un cambio, para no saltar a la primera página. */
  applyFilter(resetPage = true): void {
    this.filtered = this.devices.filter((d) => this.matches(d, this.filter));
    if (resetPage) this.page = 1;
    this.paginate();
  }

  paginate(): void {
    this.lastPage = Math.max(1, Math.ceil(this.filtered.length / this.perPage));
    this.page = Math.min(this.page, this.lastPage);
    this.paged = this.filtered.slice((this.page - 1) * this.perPage, this.page * this.perPage);
  }

  sessionsOf(device: Device): number {
    return this.sessionsByEmployee.get(device.employee_id) ?? 0;
  }

  private matches(device: Device, filter: Filter): boolean {
    if (filter === 'session') return !!device.has_session;
    if (filter === 'closed') return !device.revoked_at && !device.has_session;
    if (filter === 'blocked') return !!device.revoked_at;
    return true;
  }

  ownerName(device: Device): string {
    return `${device.employee?.first_name ?? ''} ${device.employee?.last_name ?? ''}`.trim();
  }

  approveDevice(device: Device): void {
    const owner = this.ownerName(device);
    const done = this.dialog.processing();
    this.usuarioService.approveDevice(device.id).subscribe({
      next: () => {
        done();
        this.toast.success(`${owner} puede volver a iniciar sesión en este celular.`, { title: 'Celular desbloqueado' });
        this.loadDevices();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        this.loadDevices();
      },
    });
  }

  async revokeDevice(device: Device): Promise<void> {
    const owner = this.ownerName(device);
    const confirmed = await this.dialog.confirm({
      title: '¿Bloquear este celular?',
      text: `Se cerrará la sesión de ${owner} en "${device.name || device.device_identifier}" y no podrá volver a entrar desde él hasta que lo desbloquees. Sus checadas se conservan.`,
      confirmText: 'Bloquear',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.usuarioService.revokeDevice(device.id).subscribe({
      next: () => {
        done();
        this.toast.success(`${owner} ya no puede entrar desde ese celular.`, { title: 'Celular bloqueado' });
        this.loadDevices();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        this.loadDevices();
      },
    });
  }
}
