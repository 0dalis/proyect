import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';

/** Portada: mensaje principal y la maqueta del celular y el kiosko. */
@Component({
  selector: 'app-landing-hero',
  standalone: true,
  imports: [NgFor, RouterLink],
  templateUrl: './landing-hero.component.html',
  styleUrl: './landing-hero.component.css',
})
export class LandingHeroComponent {
  /** Celdas del QR de la maqueta. */
  cells = Array.from({ length: 16 }, (_, i) => i + 1);
}
