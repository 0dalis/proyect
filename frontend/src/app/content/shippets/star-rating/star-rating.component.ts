import { NgFor, NgIf } from '@angular/common';
import { booleanAttribute, Component, EventEmitter, HostBinding, Input, Output } from '@angular/core';

export type StarState = 'full' | 'half' | 'empty';

/** Estado de cada una de las 5 estrellas para una calificación (0.5 en 0.5). */
export function starStates(score: number): StarState[] {
  return [1, 2, 3, 4, 5].map((star) => (score >= star ? 'full' : score >= star - 0.5 ? 'half' : 'empty'));
}

/** Redondea a la media estrella más cercana, entre `min` y 5. */
export function clampScore(value: number, min = 1): number {
  return Math.min(5, Math.max(min, Math.round(value * 2) / 2));
}

export const SCORE_LABELS: Record<number, string> = {
  1: 'Muy mala',
  1.5: 'Muy mala',
  2: 'Mala',
  2.5: 'Regular',
  3: 'Regular',
  3.5: 'Buena',
  4: 'Buena',
  4.5: 'Muy buena',
  5: 'Excelente',
};

/**
 * Uso:
 *   <app-star-rating [(value)]="score" size="lg" label="Calificación"></app-star-rating>
 *   <app-star-rating [value]="4.5" [readonly]="true" size="sm"></app-star-rating>
 *
 * Inputs: value (0), readonly (false; basta escribir el atributo `readonly`), size: 'sm' | 'md' | 'lg' ('md'), label ('Calificación').
 * Outputs: valueChange: number → al elegir (de 1 a 5, en medias estrellas).
 * La mitad izquierda de cada estrella vale media. Teclado: flechas (±0.5), Inicio y Fin.
 */
@Component({
  selector: 'app-star-rating',
  standalone: true,
  imports: [NgFor, NgIf],
  templateUrl: './star-rating.component.html',
  styleUrl: './star-rating.component.css',
})
export class StarRatingComponent {
  @Input() value = 0;
  @Input({ transform: booleanAttribute }) @HostBinding('class.readonly') readonly = false;
  @Input() @HostBinding('attr.data-size') size: 'sm' | 'md' | 'lg' = 'md';
  @Input() label = 'Calificación';
  @Output() valueChange = new EventEmitter<number>();

  hovered = 0;

  get shown(): number {
    return this.hovered || this.value;
  }

  trackByIndex = (index: number) => index;

  get states(): StarState[] {
    return starStates(this.shown);
  }

  get text(): string {
    return SCORE_LABELS[this.shown] ?? '';
  }

  hover(event: MouseEvent, star: number): void {
    if (!this.readonly) {
      this.hovered = clampScore(this.scoreAt(event, star));
    }
  }

  pick(event: MouseEvent, star: number): void {
    if (!this.readonly) {
      this.setValue(clampScore(this.scoreAt(event, star)));
    }
  }

  onKeydown(event: KeyboardEvent): void {
    if (this.readonly) {
      return;
    }
    const current = this.value || 0;
    const next: Record<string, number> = {
      ArrowRight: current + 0.5,
      ArrowUp: current + 0.5,
      ArrowLeft: current - 0.5,
      ArrowDown: current - 0.5,
      Home: 1,
      End: 5,
    };
    if (event.key in next) {
      event.preventDefault();
      this.setValue(clampScore(next[event.key]));
    }
  }

  /** Media estrella si el puntero está en la mitad izquierda. */
  private scoreAt(event: MouseEvent, star: number): number {
    const { left, width } = (event.currentTarget as HTMLElement).getBoundingClientRect();
    return event.clientX - left < width / 2 ? star - 0.5 : star;
  }

  private setValue(value: number): void {
    this.value = value;
    this.valueChange.emit(value);
  }
}
