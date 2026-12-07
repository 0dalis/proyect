import { DatePipe, NgClass, NgFor, NgIf, NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, OnDestroy } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive } from '@angular/router';
import { filter, Subscription } from 'rxjs';
import { canAccess } from '../../../guard/access.guard';
import { CurrentUser } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { LayoutService } from '../layout.service';
import { NavGroup, PANEL_NAVIGATION } from './navigation';
import { LEGAL } from '../../../utils/legal';

const OPEN_KEY = 'asist.sidebar.open';
const DAY_MS = 24 * 60 * 60 * 1000;

/**
 * Menú lateral. Cada grupo se despliega como cartas que bajan una tras otra
 * con un pequeño rebote (y se recogen en orden inverso). Solo hay un grupo
 * abierto a la vez: el de la página actual, o el último que abriste.
 * En escritorio es un riel de iconos que se despliega al pasar el cursor.
 */
@Component({
  selector: 'app-sidebar',
  standalone: true,
  imports: [NgFor, NgIf, NgClass, NgSwitch, NgSwitchCase, NgSwitchDefault, DatePipe, RouterLink, RouterLinkActive],
  templateUrl: './sidebar.component.html',
  styleUrl: './sidebar.component.css',
})
export class SidebarComponent implements OnDestroy {
  /** Rutas que solo se marcan activas exactas: /panel, y las que tienen otra opción debajo (Reportes → Reportes programados). */
  readonly exactPaths = new Set(
    PANEL_NAVIGATION.flatMap((group) => group.items.map((item) => item.path)).filter(
      (path, _i, all) => path === '/panel' || all.some((other) => other.startsWith(path + '/')),
    ),
  );

  user: CurrentUser | null = null;
  /** La tarjeta del plan: los mismos que entran a Suscripción. */
  showPlan = false;
  readonly legal = LEGAL;
  /** Solo los enlaces que el usuario puede abrir; grupos vacíos se ocultan. */
  groups: NavGroup[] = [];
  openGroup: string | null = this.readOpen();

  private subscriptions = new Subscription();

  constructor(
    private auth: AuthService,
    public layout: LayoutService,
    private router: Router,
  ) {
    this.subscriptions.add(
      this.auth.user$.subscribe((user) => {
        this.user = user;
        this.showPlan = !!user && canAccess(this.auth, { roles: ['owner', 'admin'] });
        this.groups = user
          ? PANEL_NAVIGATION.map((group) => ({
              ...group,
              items: group.items.filter((item) => canAccess(this.auth, item.access)),
            })).filter((group) => group.items.length > 0)
          : [];
      }),
    );
    this.openActiveGroup(this.router.url);
    this.subscriptions.add(
      this.router.events
        .pipe(filter((event) => event instanceof NavigationEnd))
        .subscribe((event) => this.openActiveGroup(event.urlAfterRedirects)),
    );
  }

  ngOnDestroy(): void {
    this.subscriptions.unsubscribe();
  }

  /** Marca del sidebar: el nombre de la empresa, con "AsistControl" de respaldo. */
  get companyName(): string {
    return this.user?.company?.name?.trim() || 'AsistControl';
  }

  get companyInitial(): string {
    return (this.companyName[0] ?? 'A').toUpperCase();
  }

  /** Qué dice la tarjeta del plan (lo más urgente primero). */
  get planState(): 'past_due' | 'canceled' | 'trial' | 'renews' | 'free' | null {
    const company = this.user?.company;
    if (!company) return null;
    if (company.status === 'past_due') return 'past_due';
    if (company.plan_ends_at) return 'canceled';
    if (company.status === 'trial' && company.trial_ends_at) return 'trial';
    if (company.plan_slug === 'free') return 'free';
    return company.renews_at ? 'renews' : null;
  }

  /** Color e ícono por plan; uno a la medida usa el azul. */
  get planChip(): string {
    return (
      {
        free: 'bg-neutral-200 text-neutral-600 dark:bg-neutral-800 dark:text-neutral-300',
        basico: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-400',
        plus: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-400',
        premium: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-400',
      }[this.user?.company?.plan_slug ?? ''] ?? 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-400'
    );
  }

  get planIcon(): string {
    return { free: 'gift', basico: 'box-seam', plus: 'stars', premium: 'gem' }[this.user?.company?.plan_slug ?? ''] ?? 'briefcase';
  }

  /** Stripe cobra un día antes de que termine la prueba. */
  get firstChargeOn(): Date | null {
    const ends = this.user?.company?.trial_ends_at;
    return ends ? new Date(new Date(ends).getTime() - DAY_MS) : null;
  }

  get trialDaysLeft(): number {
    const ends = this.user?.company?.trial_ends_at;
    return ends ? Math.max(0, Math.ceil((new Date(ends).getTime() - Date.now()) / DAY_MS)) : 0;
  }

  /** Lo que queda de la prueba, desde que empezó (started_on) hasta que termina. */
  get trialProgress(): number {
    const company = this.user?.company;
    if (!company?.trial_ends_at || !company.started_on) return 0;
    const start = new Date(company.started_on).getTime();
    const total = new Date(company.trial_ends_at).getTime() - start;
    return total > 0 ? Math.min(100, Math.max(0, ((new Date(company.trial_ends_at).getTime() - Date.now()) / total) * 100)) : 0;
  }

  /** Abrir un grupo cierra el que estaba abierto. */
  toggle(group: NavGroup): void {
    this.setOpen(this.openGroup === group.label ? null : group.label);
  }

  /** Id del contenedor de cada grupo (para aria-controls). */
  groupId(group: NavGroup): string {
    return 'nav-' + group.label.normalize('NFD').replace(/[^a-zA-Z]/g, '').toLowerCase();
  }

  private openActiveGroup(url: string): void {
    const path = url.split('?')[0];
    const active = PANEL_NAVIGATION.find((group) =>
      group.items.some((item) =>
        item.path === '/panel' ? path === '/panel' : path === item.path || path.startsWith(item.path + '/'),
      ),
    );
    if (active && this.openGroup !== active.label) {
      this.setOpen(active.label);
    }
  }

  private setOpen(label: string | null): void {
    this.openGroup = label;
    try {
      localStorage.setItem(OPEN_KEY, JSON.stringify(label ? [label] : []));
    } catch {
      // Sin almacenamiento: se recuerda solo en esta pestaña
    }
  }

  private readOpen(): string | null {
    try {
      const saved = JSON.parse(localStorage.getItem(OPEN_KEY) ?? 'null');
      if (Array.isArray(saved)) {
        return saved.find((label): label is string => typeof label === 'string') ?? null;
      }
    } catch {
      // valor dañado: se usa el predeterminado
    }
    // Primera vez: "Mi espacio" abierto
    return PANEL_NAVIGATION[0].label;
  }
}
