import { DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { Observable } from 'rxjs';
import { AccessUser, RoleName } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { UsuarioService } from '../../../services/usuario.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

const ROLE_LABELS: Record<RoleName, string> = {
  owner: 'Dueño',
  admin: 'Administrador',
  manager: 'Gerente',
  employee: 'Empleado',
};

/** Tabla de usuarios: rol, acceso a la app y al panel web, y bloqueo. */
@Component({
  selector: 'app-lista-usuarios',
  standalone: true,
  imports: [NgIf, NgFor, DatePipe, SkeletonComponent],
  templateUrl: './lista-usuarios.component.html',
  styleUrl: './lista-usuarios.component.css',
})
export class ListaUsuariosComponent implements OnInit {
  loading = true;
  users: AccessUser[] = [];
  /** El dueño puede nombrar administradores; un admin solo gerentes. */
  assignable: { value: RoleName; label: string }[] = [];

  constructor(
    private auth: AuthService,
    private usuarioService: UsuarioService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    const roles: RoleName[] = this.auth.isOwner() ? ['employee', 'manager', 'admin'] : ['employee', 'manager'];
    this.assignable = roles.map((value) => ({ value, label: ROLE_LABELS[value] }));
    this.loadUsers();
  }

  loadUsers(): void {
    this.usuarioService.users().subscribe({
      next: (users) => {
        this.users = users;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  roleLabel(role: RoleName): string {
    return ROLE_LABELS[role];
  }

  isAssignable(role: RoleName): boolean {
    return this.assignable.some((r) => r.value === role);
  }

  /** El dueño no se toca; un admin no puede modificar a otro admin. */
  canChange(user: AccessUser): boolean {
    if (user.role === 'owner' || user.id === this.auth.user?.id) {
      return false;
    }
    return this.auth.isOwner() || user.role !== 'admin';
  }

  async changeRole(user: AccessUser, event: Event): Promise<void> {
    const select = event.target as HTMLSelectElement;
    const role = select.value as RoleName;
    if (role === 'admin') {
      const confirmed = await this.dialog.confirm({
        title: `¿Nombrar administrador a ${user.name}?`,
        text: 'Podrá gestionar empleados, vacaciones, sueldos y bonos, y asignar gerentes.',
        confirmText: 'Nombrar administrador',
      });
      if (!confirmed) {
        select.value = user.role;
        return;
      }
    }
    this.run(
      this.usuarioService.updateRoles(user.id, role === 'employee' ? [] : [role]),
      `${user.name} ahora es ${this.roleLabel(role).toLowerCase()}.`,
      'Rol actualizado',
    );
  }

  toggleAccess(user: AccessUser, field: 'app_access' | 'web_access', event: Event): void {
    const enabled = (event.target as HTMLInputElement).checked;
    const channel = field === 'app_access' ? 'la app' : 'el panel web';
    this.run(
      this.usuarioService.updateAccess(user.id, { [field]: enabled }),
      `${user.name} ${enabled ? 'ya puede' : 'ya no puede'} entrar a ${channel}.`,
      'Acceso actualizado',
    );
  }

  async toggleBlock(user: AccessUser): Promise<void> {
    const blocking = !user.blocked_at;
    if (blocking) {
      const confirmed = await this.dialog.confirm({
        title: `¿Bloquear a ${user.name}?`,
        text: 'Se cerrarán sus sesiones y se revocará su celular. Su historial de asistencia se conserva.',
        confirmText: 'Bloquear acceso',
        variant: 'danger',
      });
      if (!confirmed) {
        return;
      }
    }
    this.run(
      this.usuarioService.updateAccess(user.id, { blocked: blocking }),
      blocking ? `${user.name} ya no puede entrar.` : `${user.name} puede volver a entrar.`,
      blocking ? 'Usuario bloqueado' : 'Usuario desbloqueado',
    );
  }

  /** Guarda, avisa y recarga la tabla (también si falló, para deshacer el cambio visual). */
  private run(request: Observable<unknown>, success: string, title: string): void {
    const done = this.dialog.processing();
    request.subscribe({
      next: () => {
        done();
        this.toast.success(success, { title });
        this.loadUsers();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        this.loadUsers();
      },
    });
  }
}
