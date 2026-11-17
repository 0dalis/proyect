import { Directive, ElementRef, Input, OnDestroy, OnInit } from '@angular/core';

export type RevealVariant = '' | 'up' | 'left' | 'right' | 'zoom';

/** Desde dónde llega cada variante (x, y, escala). */
const FROM: Record<RevealVariant, [string, string, number]> = {
  '': ['0px', '24px', 1],
  up: ['0px', '24px', 1],
  left: ['-40px', '0px', 1],
  right: ['40px', '0px', 1],
  zoom: ['0px', '12px', 0.94],
};

/**
 * Aparición al hacer scroll: el elemento entra suave cuando llega al viewport
 * y se desvanece al salir (hacia arriba si salió por arriba).
 *
 *   <div appReveal="left" [revealIndex]="i">…</div>   (variante: up | left | right | zoom)
 *
 * Usa la Web Animations API y no clases CSS, para que funcione dentro de
 * cualquier componente hijo sin estilos globales. `revealIndex` escalona la entrada.
 */
@Directive({
  selector: '[appReveal]',
  standalone: true,
})
export class RevealDirective implements OnInit, OnDestroy {
  @Input() appReveal: RevealVariant = '';
  @Input() revealIndex = 0;

  private observer?: IntersectionObserver;
  private shown = false;

  constructor(private el: ElementRef<HTMLElement>) {}

  ngOnInit(): void {
    const target = this.el.nativeElement;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || typeof IntersectionObserver === 'undefined' || !target.animate) {
      return;
    }
    target.style.opacity = '0';

    this.observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          this.shown = true;
          this.play(true, false);
        } else if (this.shown) {
          // Solo se desvanece si ya había aparecido
          this.shown = false;
          this.play(false, entry.boundingClientRect.top < 0);
        }
      },
      { threshold: 0.12, rootMargin: '0px 0px -32px 0px' },
    );
    this.observer.observe(target);
  }

  ngOnDestroy(): void {
    this.observer?.disconnect();
  }

  private play(entering: boolean, above: boolean): void {
    const [x, y, scale] = FROM[this.appReveal] ?? FROM[''];
    const hidden = { opacity: 0, translate: `${x} ${above ? `calc(${y} * -1)` : y}`, scale: `${scale}` };
    const visible = { opacity: 1, translate: '0 0', scale: '1' };
    this.el.nativeElement.animate(entering ? [hidden, visible] : [visible, hidden], {
      duration: entering ? 650 : 400,
      // Al salir no hay escalonado: se va todo junto y más rápido
      delay: entering ? this.revealIndex * 80 : 0,
      easing: entering ? 'cubic-bezier(0.22, 1, 0.36, 1)' : 'ease-in',
      fill: 'both',
    });
  }
}
