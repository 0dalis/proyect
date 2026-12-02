import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, OnInit, Output } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Observable, catchError, forkJoin, of } from 'rxjs';
import { AccessUser, Employee, RoleName } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { UsuarioService } from '../../../services/usuario.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { APP_STATUS } from '../../../utils/labels';
import { HelpTipComponent } from '../../shippets/help-tip/help-tip.component';
import { PAGE_SIZES, PaginatorComponent } from '../../shippets/paginator/paginator.component';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

const ROLE_LABELS: Record<RoleName, string> = {
  owner: 'Dueño',
  admin: 'Administrador',
  manager: 'Gerente',
  employee: 'Empleado',
};

type Filter = 'all' | 'admins' | 'manager' | 'employee' | 'never' | 'kiosk' | 'blocked';

/** Una fila: una cuenta (entra a la app o al panel) o un empleado sin cuenta, que solo checa en el kiosko. */
export type AccessRow = { user: AccessUser; kiosk?: never } | { kiosk: Employee; user?: never };

/** Sin acentos ni mayúsculas, para buscar "Martinez" con "martínez". */
const normalize = (text: string) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

/** Tabla de usuarios: búsqueda, filtro por rol, rol, acceso a la app y al panel web, y bloqueo. */
@Component({
  selector: 'app-lista-usuarios',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, FormsModule, RouterLink, SkeletonComponent, HelpTipComponent, PaginatorComponent],
  templateUrl: './lista-usuarios.component.html',
  styleUrl: './lista-usuarios.component.css',
})
export class ListaUsuariosComponent implements OnInit {
  loading = true;
  users: AccessUser[] = [];
  /** El dueño puede nombrar administradores; un admin solo gerentes. */
  assignable: { value: RoleName; label: string }[] = [];
  /** Avisa al contenedor para su resumen. */
  @Output() loaded = new EventEmitter<{ users: AccessUser[]; kioskOnly: number }>();
  /** Empleados activos sin cuenta: checan solo en el kiosko. */
  kioskOnly: Employee[] = [];
  appStatusHint = APP_STATUS.pending.hint;

  search = '';
  filter: Filter = 'all';
  filters: { value: Filter; label: string }[] = [
    { value: 'all', label: 'Todos' },
    { value: 'admins', label: 'Dueño y administradores' },
    { value: 'manager', label: 'Gerentes' },
    { value: 'employee', label: 'Empleados' },
    { value: 'never', label: 'Aún no entran' },
    { value: 'kiosk', label: 'Solo kiosko' },
    { value: 'blocked', label: 'Bloqueados' },
  ];
  counts: Record<Filter, number> = { all: 0, admins: 0, manager: 0, employee: 0, never: 0, kiosk: 0, blocked: 0 };
  filtered: AccessRow[] = [];
  paged: AccessRow[] = [];
  page = 1;
  perPage = PAGE_SIZES[1];
  lastPage = 1;

  trackByRow = (_: number, row: AccessRow) => (row.user ? `u${row.user.id}` : `e${row.kiosk!.id}`);
  trackByValue = (_: number, item: { value: string }) => item.value;

  constructor(
    public auth: AuthService,
    private usuarioService: UsuarioService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    const roles: RoleName[] = this.auth.isOwner() ? ['employee', 'manager', 'admin'] : ['employee', 'manager'];
    this.assignable = roles.map((value) => ({ value, label: ROLE_LABELS[value] }));
    this.loadUsers();
  }

  loadUsers(): void {
    forkJoin({
      users: this.usuarioService.users(),
      // Si no puede ver empleados, la lista queda solo con las cuentas
      employees: this.empleadoService.active().pipe(catchError(() => of([] as Employee[]))),
    }).subscribe({
      next: ({ users, employees }) => {
        const withAccount = new Set(users.map((u) => u.employee_id));
        this.users = users;
        this.kioskOnly = employees.filter((e) => !e.user_id && !withAccount.has(e.id));
        this.loading = false;
        const rows = this.rows();
        this.counts = Object.fromEntries(
          this.filters.map((f) => [f.value, rows.filter((row) => this.matches(row, f.value)).length]),
        ) as Record<Filter, number>;
        this.applyFilter(false);
        this.loaded.emit({ users, kioskOnly: this.kioskOnly.length });
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  /** resetPage=false al recargar tras un cambio, para no saltar a la primera página. */
  applyFilter(resetPage = true): void {
    const term = normalize(this.search.trim());
    this.filtered = this.rows().filter((row) => this.matches(row, this.filter) && (!term || normalize(this.searchText(row)).includes(term)));
    if (resetPage) this.page = 1;
    this.paginate();
  }

  paginate(): void {
    this.lastPage = Math.max(1, Math.ceil(this.filtered.length / this.perPage));
    this.page = Math.min(this.page, this.lastPage);
    this.paged = this.filtered.slice((this.page - 1) * this.perPage, this.page * this.perPage);
  }

  /** Cuentas primero (como las ordena el servidor) y al final quienes solo usan el kiosko. */
  private rows(): AccessRow[] {
    return [...this.users.map((user) => ({ user })), ...this.kioskOnly.map((kiosk) => ({ kiosk }))];
  }

  private searchText(row: AccessRow): string {
    return row.user
      ? `${row.user.name} ${row.user.email}`
      : `${row.kiosk!.first_name} ${row.kiosk!.last_name} ${row.kiosk!.email ?? ''} ${row.kiosk!.employee_code}`;
  }

  /** Tiene la app pero no ha entrado (misma regla que Empleados y la ficha: User::appStatusOf). */
  neverLoggedIn(user: AccessUser): boolean {
    return user.app_status === 'pending';
  }

  private matches(row: AccessRow, filter: Filter): boolean {
    if (filter === 'all') return true;
    if (filter === 'kiosk') return !!row.kiosk;
    const user = row.user;
    if (!user) return false;
    switch (filter) {
      case 'never':
        return this.neverLoggedIn(user);
      case 'blocked':
        return !!user.blocked_at;
      case 'admins':
        return user.role === 'owner' || user.role === 'admin';
      default:
        return user.role === (filter as RoleName);
    }
  }

  initials(name: string): string {
    return name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((w) => w[0].toUpperCase())
      .join('');
  }

  avatarClass(user: AccessUser): string {
    return {
      owner: 'bg-blue-600 text-white',
      admin: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
      manager: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
      employee: 'bg-neutral-100 text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300',
    }[user.role];
  }

  roleBadge(role: RoleName): string {
    return role === 'owner' ? 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-400' : '';
  }

  /** Por qué no se puede tocar a este usuario (tooltip). */
  lockedReason(user: AccessUser): string {
    if (user.role === 'owner') return 'Al dueño no se le puede cambiar el rol ni el acceso.';
    if (user.id === this.auth.user?.id) return 'No puedes cambiar tu propio rol o acceso.';
    if (user.role === 'admin' && !this.auth.isOwner()) return 'Solo el dueño puede cambiar a un administrador.';
    return '';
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
