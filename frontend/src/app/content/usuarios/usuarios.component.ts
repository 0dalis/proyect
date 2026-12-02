import { NgFor, NgIf } from '@angular/common';
import { Component } from '@angular/core';
import { AccessUser, Device } from '../../models';
import { AuthService } from '../../services/auth.service';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { DispositivosComponent } from './dispositivos/dispositivos.component';
import { ListaUsuariosComponent } from './lista-usuarios/lista-usuarios.component';
import { PermisosComponent } from './permisos/permisos.component';

type Tab = 'usuarios' | 'celulares' | 'permisos';

/** Usuarios y roles en pestañas: cada sección (usuarios, celulares y permisos) es un componente hijo. */
@Component({
  selector: 'app-usuarios',
  standalone: true,
  imports: [NgIf, NgFor, PageHeaderComponent, ListaUsuariosComponent, DispositivosComponent, PermisosComponent],
  templateUrl: './usuarios.component.html',
  styleUrl: './usuarios.component.css',
})
export class UsuariosComponent {
  tab: Tab = 'usuarios';
  tabs: { value: Tab; label: string; icon: string }[] = [
    { value: 'usuarios', label: 'Usuarios', icon: 'people' },
    { value: 'celulares', label: 'Celulares', icon: 'phone' },
    { value: 'permisos', label: 'Permisos por rol', icon: 'shield-lock' },
  ];
  stats = { users: 0, web: 0, app: 0, never: 0, kioskOnly: 0, blocked: 0, sessions: 0, blockedDevices: 0 };

  constructor(public auth: AuthService) {}

  get canSeePermissions(): boolean {
    return this.auth.can('roles.assign');
  }

  trackByValue = (_: number, t: { value: Tab }) => t.value;

  onUsers({ users, kioskOnly }: { users: AccessUser[]; kioskOnly: number }): void {
    const active = users.filter((u) => !u.blocked_at);
    this.stats = {
      ...this.stats,
      users: users.length + kioskOnly,
      kioskOnly,
      never: users.filter((u) => u.app_status === 'pending').length,
      web: active.filter((u) => u.web_access).length,
      app: active.filter((u) => u.app_access).length,
      blocked: users.length - active.length,
    };
  }

  onDevices(devices: Device[]): void {
    this.stats = {
      ...this.stats,
      sessions: devices.filter((d) => d.has_session).length,
      blockedDevices: devices.filter((d) => d.revoked_at).length,
    };
  }
}
