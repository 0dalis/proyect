import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { Device } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { UsuarioService } from '../../../services/usuario.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

/** Celulares registrados: cada empleado checa desde uno solo, que se autoriza o revoca aquí. */
@Component({
  selector: 'app-dispositivos',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, SkeletonComponent],
  templateUrl: './dispositivos.component.html',
  styleUrl: './dispositivos.component.css',
})
export class DispositivosComponent implements OnInit {
  loading = true;
  devices: Device[] = [];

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
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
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
        this.toast.success(`${owner} ya puede checar desde este celular.`, { title: 'Celular autorizado' });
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
      title: '¿Revocar este celular?',
      text: `${owner} no podrá checar desde "${device.name || device.device_identifier}" hasta que lo autorices de nuevo.`,
      confirmText: 'Revocar',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.usuarioService.revokeDevice(device.id).subscribe({
      next: () => {
        done();
        this.toast.success(`${owner} ya no puede checar desde ese celular.`, { title: 'Celular revocado' });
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
