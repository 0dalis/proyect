import { Component } from '@angular/core';
import { ThemeService } from '../../../services/theme.service';

/**
 * Uso: <app-theme-toggle></app-theme-toggle>
 * Botón sol / luna que cambia entre modo claro y oscuro (ThemeService.toggle()).
 * Sin inputs ni outputs.
 */
@Component({
  selector: 'app-theme-toggle',
  standalone: true,
  templateUrl: './theme-toggle.component.html',
  styleUrl: './theme-toggle.component.css',
})
export class ThemeToggleComponent {
  constructor(public theme: ThemeService) {}
}
