import { NgIf } from '@angular/common';
import { Component, Input } from '@angular/core';

/**
 * Uso:
 *   <app-page-header heading="Empleados" description="Altas, bajas y credenciales.">
 *     <button class="btn btn-primary">Nuevo</button>   ← acciones a la derecha (proyectadas)
 *   </app-page-header>
 *
 * Inputs: heading (título), description (opcional).
 */
@Component({
  selector: 'app-page-header',
  standalone: true,
  imports: [NgIf],
  templateUrl: './page-header.component.html',
  styleUrl: './page-header.component.css',
})
export class PageHeaderComponent {
  @Input() heading = '';
  @Input() description?: string | null;
}
