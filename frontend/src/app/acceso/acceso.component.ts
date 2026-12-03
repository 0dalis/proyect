import { Location, NgClass } from '@angular/common';
import { Component } from '@angular/core';
import { Title } from '@angular/platform-browser';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { LoginComponent } from '../login/login.component';
import { RegistroComponent } from '../registro/registro.component';

type Mode = 'login' | 'registro';

/**
 * Login y registro en una sola tarjeta: un panel azul se desliza de un lado al otro
 * (como el acceso del proyecto anterior). /login y /registro abren la misma pantalla,
 * cada una de su lado; al cambiar solo se reescribe la URL, sin recargar.
 */
@Component({
  selector: 'app-acceso',
  standalone: true,
  imports: [NgClass, RouterLink, ThemeToggleComponent, LoginComponent, RegistroComponent],
  templateUrl: './acceso.component.html',
  styleUrl: './acceso.component.css',
  host: { class: 'grid min-h-screen place-items-center px-4 py-6' },
})
export class AccesoComponent {
  mode: Mode;

  constructor(
    route: ActivatedRoute,
    private location: Location,
    private title: Title,
  ) {
    this.mode = route.snapshot.data['mode'] === 'registro' ? 'registro' : 'login';
  }

  show(mode: Mode): void {
    if (mode === this.mode) return;
    this.mode = mode;
    // Conserva los parámetros (?returnUrl, ?verified…) al volver a /login
    this.location.replaceState(`/${mode}`, mode === 'login' ? location.search.slice(1) : '');
    this.title.setTitle(`${mode === 'login' ? 'Iniciar sesión' : 'Crear cuenta'} · AsistControl`);
  }
}
