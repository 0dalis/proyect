import { NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { RoleRow, UsuarioService } from '../../../services/usuario.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';

/** Matriz roles × permisos. Solo el dueño la modifica; los `locked` no aplican a ese rol. */
@Component({
  selector: 'app-permisos',
  standalone: true,
  imports: [NgIf, NgFor, HelpTipComponent],
  templateUrl: './permisos.component.html',
  styleUrl: './permisos.component.css',
})
export class PermisosComponent implements OnInit {
  roles: RoleRow[] = [];
  catalog: { name: string; label: string }[] = [];
  descriptions: Record<string, string> = {
    owner: 'Todo. Es el único que cambia estos permisos.',
    admin: 'Gestiona a toda la empresa.',
    manager: 'Solo la gente de sus áreas.',
  };

  trackByName = (_: number, item: { name: string }) => item.name;

  constructor(
    public auth: AuthService,
    private usuarioService: UsuarioService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.loadMatrix();
  }

  loadMatrix(): void {
    this.usuarioService.roleMatrix().subscribe({
      next: (data) => {
        // El rol empleado no tiene permisos de panel que configurar
        this.roles = data.roles
          .filter((role) => role.name !== 'employee')
          // El dueño primero: es la referencia de "todo"
          .sort((a, b) => Number(b.name === 'owner') - Number(a.name === 'owner'));
        this.catalog = data.catalog;
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  togglePermission(role: RoleRow, permission: string): void {
    const permissions = role.permissions.includes(permission)
      ? role.permissions.filter((p) => p !== permission)
      : [...role.permissions, permission];
    const done = this.dialog.processing();
    this.usuarioService.updateRolePermissions(role.name, permissions).subscribe({
      next: (result) => {
        done();
        this.toast.success(this.catalog.find((c) => c.name === permission)?.label ?? permission, {
          title: permissions.includes(permission) ? `Permiso otorgado a ${role.label}` : `Permiso quitado a ${role.label}`,
          duration: 2500,
        });
        role.permissions = result.permissions;
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        // Recarga para que el checkbox vuelva a su estado real
        this.loadMatrix();
      },
    });
  }
}
