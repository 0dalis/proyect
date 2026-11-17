import { NgClass, NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { ThemeMode, ThemeService } from '../../../services/theme.service';

/** Claro, oscuro o igual que el sistema. Se guarda en este navegador. */
@Component({
  selector: 'app-perfil-apariencia',
  standalone: true,
  imports: [NgFor, NgClass],
  templateUrl: './perfil-apariencia.component.html',
  styleUrl: '../perfil-seccion.css',
})
export class PerfilAparienciaComponent {
  modes: { value: ThemeMode; label: string; icon: string }[] = [
    { value: 'light', label: 'Claro', icon: 'sun' },
    { value: 'dark', label: 'Oscuro', icon: 'moon-stars' },
    { value: 'system', label: 'Sistema', icon: 'circle-half' },
  ];

  constructor(public theme: ThemeService) {}
}
