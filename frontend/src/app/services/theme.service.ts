import { Injectable } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { BehaviorSubject, filter } from 'rxjs';

export type ThemeMode = 'light' | 'dark' | 'system';

/** El landing (con sus páginas legales) y el sistema guardan cada uno su tema. */
export type ThemeScope = 'landing' | 'system' | 'kiosk';

const STORAGE_KEYS: Record<ThemeScope, string> = {
  system: 'asist.theme',
  landing: 'asist.theme.landing',
  kiosk: 'asist.theme.kiosk', // lo elige el panel (Kioskos) y el kiosko lo guarda al conectarse
};

/** Misma regla que el script de index.html: "/" y "/legal/*" son del landing; /kiosko, el tema que le da el panel. */
export function themeScopeOf(url: string): ThemeScope {
  const path = url.split(/[?#]/)[0];
  if (path.startsWith('/kiosko')) return 'kiosk';
  return path === '/' || path === '' || path.startsWith('/legal') ? 'landing' : 'system';
}

/**
 * Modo claro / oscuro / sistema de este navegador, por separado para el
 * landing y para el sistema: cambiar uno no afecta al otro. index.html aplica
 * lo guardado antes de que cargue Angular para no parpadear.
 *
 * `mode` es lo elegido en la sección actual; `isDark` lo que se ve; `isDark$`
 * avisa al cambiar (las gráficas lo usan para redibujarse).
 */
@Injectable({ providedIn: 'root' })
export class ThemeService {
  scope: ThemeScope = themeScopeOf(location.pathname);
  mode: ThemeMode = this.readMode();
  isDark = false;
  isDark$ = new BehaviorSubject<boolean>(false);

  private media = window.matchMedia?.('(prefers-color-scheme: dark)');

  constructor(private router: Router) {
    this.media?.addEventListener?.('change', () => this.apply(false));
    this.apply(false);

    // Al pasar del landing al sistema (o al revés) se aplica el tema de esa sección
    this.router.events
      .pipe(filter((event) => event instanceof NavigationEnd))
      .subscribe((event) => {
        const scope = themeScopeOf((event as NavigationEnd).urlAfterRedirects);
        if (scope !== this.scope) {
          this.scope = scope;
          this.mode = this.readMode();
          this.apply(false);
        }
      });
  }

  setMode(mode: ThemeMode): void {
    this.mode = mode;
    try {
      localStorage.setItem(STORAGE_KEYS[this.scope], mode);
    } catch {
      // Sin almacenamiento: dura lo que la pestaña
    }
    this.apply(true);
  }

  toggle(): void {
    this.setMode(this.isDark ? 'light' : 'dark');
  }

  private apply(animate: boolean): void {
    const root = document.documentElement;
    if (animate) {
      root.classList.add('theme-transition');
      setTimeout(() => root.classList.remove('theme-transition'), 300);
    }
    this.isDark = this.mode === 'system' ? !!this.media?.matches : this.mode === 'dark';
    root.classList.toggle('dark', this.isDark);
    if (this.isDark$.value !== this.isDark) {
      this.isDark$.next(this.isDark);
    }
  }

  private readMode(): ThemeMode {
    try {
      const saved = localStorage.getItem(STORAGE_KEYS[this.scope]);
      if (saved === 'light' || saved === 'dark' || saved === 'system') return saved;
      // El kiosko arranca claro hasta que el panel diga otra cosa
      return this.scope === 'kiosk' ? 'light' : 'system';
    } catch {
      return 'system';
    }
  }
}
