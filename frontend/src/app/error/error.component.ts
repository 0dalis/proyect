import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

/** Página 404: cualquier ruta que no existe. */
@Component({
  selector: 'app-error',
  standalone: true,
  imports: [RouterLink],
  templateUrl: './error.component.html',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class ErrorComponent {}
