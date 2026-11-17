import { CurrencyPipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Plan } from '../../models';
import { quote, Quote, yearlyTotal } from '../pricing';
import { RevealDirective } from '../reveal.directive';

/**
 * Precios: calculadora (empleados y oficinas), pago mensual o anual y una
 * tarjeta por plan con su costo estimado. El plan más barato que alcanza
 * se marca como recomendado. La última tarjeta es "¿Necesitas más?".
 */
@Component({
  selector: 'app-landing-pricing',
  standalone: true,
  imports: [NgClass, NgFor, NgIf, CurrencyPipe, RouterLink, RevealDirective],
  templateUrl: './landing-pricing.component.html',
  styleUrl: './landing-pricing.component.css',
})
export class LandingPricingComponent implements OnChanges {
  @Input() plans: Plan[] = [];
  @Input() plansError = false;
  @Input() whatsappUrl: string | null = null;
  @Input() employees = 20;
  @Input() offices = 1;
  @Output() employeesChange = new EventEmitter<number>();
  @Output() officesChange = new EventEmitter<number>();
  /** "Déjanos tus datos" en la tarjeta del plan a la medida. */
  @Output() askCustom = new EventEmitter<void>();

  /** Precios anuales: 11 meses, uno de regalo. */
  yearly = false;
  yearlyTotal = yearlyTotal;

  /** Carrusel 3D: tarjeta al frente (los planes y al final "¿Necesitas más?"). */
  activeSlide = 0;
  private swipeStart: number | null = null;

  // Al llegar los planes o mover la calculadora, gira hasta el plan recomendado
  ngOnChanges(): void {
    this.goToRecommended();
  }

  get slideCount(): number {
    return this.plans.length + 1;
  }

  get slides(): number[] {
    return Array.from({ length: this.slideCount }, (_, i) => i);
  }

  goTo(index: number): void {
    this.activeSlide = Math.min(Math.max(index, 0), this.slideCount - 1);
  }

  /** Distancia de la tarjeta a la activa (negativa = a la izquierda); el CSS calcula giro y profundidad. */
  offset(index: number): number {
    return index - this.activeSlide;
  }

  distance(index: number): number {
    return Math.abs(this.offset(index));
  }

  swipeFrom(event: PointerEvent): void {
    this.swipeStart = event.clientX;
  }

  swipeTo(event: PointerEvent): void {
    if (this.swipeStart === null) {
      return;
    }
    const delta = event.clientX - this.swipeStart;
    this.swipeStart = null;
    if (Math.abs(delta) > 50) {
      this.goTo(this.activeSlide + (delta < 0 ? 1 : -1));
    }
  }

  private goToRecommended(): void {
    const index = this.quotes.findIndex((item) => item.plan.slug === this.recommended);
    this.activeSlide = index >= 0 ? index : 0;
  }

  get quotes(): { plan: Plan; quote: Quote }[] {
    return this.plans.map((plan) => ({ plan, quote: quote(plan, this.employees, this.offices) }));
  }

  /** quotes crea objetos nuevos en cada ciclo: sin trackBy, ngFor recrea las tarjetas y la animación las deja invisibles. */
  trackBySlug(_index: number, item: { plan: Plan }): string {
    return item.plan.slug;
  }

  /** Slug del plan más barato en el que cabe la empresa. */
  get recommended(): string | null {
    const fitting = this.quotes.filter((item) => item.quote.fits);
    return fitting.length ? fitting.reduce((a, b) => (a.quote.total <= b.quote.total ? a : b)).plan.slug : null;
  }

  setEmployees(event: Event): void {
    this.employees = Math.max(1, Number((event.target as HTMLInputElement).value) || 1);
    this.employeesChange.emit(this.employees);
    this.goToRecommended();
  }

  setOffices(event: Event): void {
    this.offices = Math.max(1, Number((event.target as HTMLInputElement).value) || 1);
    this.officesChange.emit(this.offices);
    this.goToRecommended();
  }
}
