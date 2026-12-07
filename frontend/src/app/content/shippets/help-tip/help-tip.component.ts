import { NgIf } from '@angular/common';
import { Component, ElementRef, Input } from '@angular/core';

/**
 * Icono "?" con un tooltip de ayuda. Se abre con hover, con foco de teclado y al tocarlo (el toque da foco).
 * El tooltip es `fixed` y se acomoda dentro de la pantalla: no lo recorta una tarjeta con overflow-hidden.
 *   <app-help-tip text="Qué significa este campo"></app-help-tip>
 */
@Component({
  selector: 'app-help-tip',
  standalone: true,
  imports: [NgIf],
  host: {
    class: 'relative inline-flex align-middle',
    '(mouseenter)': 'show()',
    '(mouseleave)': 'hide()',
    '(focusin)': 'show()',
    '(focusout)': 'hide()',
    '(window:scroll)': 'hide()',
  },
  template: `
    <button
      type="button"
      class="grid size-5 cursor-help place-items-center rounded-full text-neutral-400 hover:text-neutral-600 focus-visible:text-blue-600 focus-visible:outline-none dark:hover:text-neutral-300"
      [attr.aria-label]="'Ayuda: ' + text"
    >
      <i class="bi bi-question-circle text-[13px]" aria-hidden="true"></i>
    </button>
    <span
      *ngIf="position"
      role="tooltip"
      class="pointer-events-none fixed z-[60] w-64 rounded-lg bg-neutral-900 px-3 py-2 text-xs leading-snug font-normal tracking-normal text-white normal-case shadow-lg dark:bg-neutral-700"
      [style.left.px]="position.left"
      [style.top.px]="position.top"
      [style.transform]="position.above ? 'translateY(-100%)' : null"
    >
      {{ text }}
    </span>
  `,
})
export class HelpTipComponent {
  @Input() text = '';
  position: { left: number; top: number; above: boolean } | null = null;

  private static readonly WIDTH = 256; // w-64
  private static readonly MARGIN = 8;

  constructor(private host: ElementRef<HTMLElement>) {}

  show(): void {
    const icon = this.host.nativeElement.getBoundingClientRect();
    const { WIDTH, MARGIN } = HelpTipComponent;
    // Centrado sobre el icono, sin salirse por los lados
    const left = Math.min(Math.max(icon.left + icon.width / 2 - WIDTH / 2, MARGIN), window.innerWidth - WIDTH - MARGIN);
    // Arriba del icono; si no cabe (cerca del borde superior), abajo
    const above = icon.top > 140;
    this.position = { left, top: above ? icon.top - 6 : icon.bottom + 6, above };
  }

  hide(): void {
    this.position = null;
  }
}
