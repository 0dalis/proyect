import { NgFor } from '@angular/common';
import { Component, ElementRef, Input, ViewChild } from '@angular/core';
import { StarRatingComponent } from '../../content/shippets/star-rating/star-rating.component';
import { Testimonials } from '../../models';
import { RevealDirective } from '../reveal.directive';

/** Carrusel con las opiniones que el Super Admin eligió mostrar. */
@Component({
  selector: 'app-landing-testimonials',
  standalone: true,
  imports: [NgFor, StarRatingComponent, RevealDirective],
  templateUrl: './landing-testimonials.component.html',
  styleUrl: './landing-testimonials.component.css',
})
export class LandingTestimonialsComponent {
  @Input({ required: true }) reviews!: Testimonials;
  @ViewChild('track') track?: ElementRef<HTMLElement>;

  /** Recorre el carrusel una tarjeta hacia un lado (-1 izquierda, 1 derecha). */
  scroll(direction: number): void {
    const track = this.track?.nativeElement;
    const card = track?.firstElementChild as HTMLElement | null;
    if (track && card) {
      track.scrollBy({ left: direction * (card.offsetWidth + 20), behavior: 'smooth' });
    }
  }
}
