import { CurrencyPipe, DatePipe, NgFor, NgIf } from '@angular/common';
import { Component, ElementRef, EventEmitter, Input, OnDestroy, Output, ViewChild } from '@angular/core';
import { delay, Observable, of, switchMap, throwError } from 'rxjs';
import { BillingInterval, ChoosePlanResult, Plan, PlanOptions } from '../../../models';
import { BillingService, PlanContext } from '../../../services/billing.service';
import { CardForm, StripeService } from '../../../services/stripe.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';

/**
 * Uso:
 *   <app-plan-checkout context="onboarding" [options]="opciones" (completed)="finished($event)"></app-plan-checkout>
 *
 * Inputs: context: 'onboarding' | 'billing' (obligatorio), options: PlanOptions (obligatorio,
 *         de BillingService.options(context)).
 * Outputs: completed: ChoosePlanResult → el plan quedó activo.
 * Elige plan (mensual o anual; el anual cobra 11 meses) y registra la tarjeta en
 * Stripe. Free no pide tarjeta ni tiene prueba; en modo demo no se pide tarjeta.
 */
@Component({
  selector: 'app-plan-checkout',
  standalone: true,
  imports: [NgFor, NgIf, CurrencyPipe, DatePipe],
  templateUrl: './plan-checkout.component.html',
  styleUrl: './plan-checkout.component.css',
})
export class PlanCheckoutComponent implements OnDestroy {
  @Input() context: PlanContext = 'onboarding';
  @Input() options!: PlanOptions;
  @Output() completed = new EventEmitter<ChoosePlanResult>();

  @ViewChild('card') cardHost?: ElementRef<HTMLElement>;

  interval: BillingInterval = 'month';
  selectedSlug: string | null = null;
  cardLoading = false;
  cardComplete = false;
  cardError: string | null = null;
  submitting = false;

  private cardForm: CardForm | null = null;

  constructor(
    private billing: BillingService,
    private stripe: StripeService,
    private toast: ToastService,
  ) {}

  get selected(): Plan | null {
    return this.options.plans.find((plan) => plan.slug === this.selectedSlug) ?? null;
  }

  get firstTime(): boolean {
    return this.context === 'onboarding';
  }

  get demo(): boolean {
    return this.options.billing_mode === 'demo';
  }

  get needsCard(): boolean {
    return !!this.selected && !this.selected.is_free;
  }

  /** Fin de la prueba y fecha del primer cobro (un día antes). */
  get trialEnds(): Date {
    return this.addDays(this.selected?.trial_days ?? 0);
  }

  get chargeOn(): Date {
    return this.addDays((this.selected?.trial_days ?? 0) - 1);
  }

  get canSubmit(): boolean {
    const plan = this.selected;
    return (
      !!plan && !this.submitting && !this.isCurrent(plan) && (!this.needsCard || this.demo || this.cardComplete)
    );
  }

  ngOnDestroy(): void {
    this.cardForm?.element.destroy();
  }

  price(plan: Plan): number {
    return this.interval === 'year' ? plan.yearly_price : Number(plan.monthly_price);
  }

  monthlyEquivalent(plan: Plan): number {
    return plan.yearly_price / 12;
  }

  isCurrent(plan: Plan): boolean {
    return !this.firstTime && plan.slug === this.options.current_plan;
  }

  select(plan: Plan): void {
    if (this.isCurrent(plan)) {
      return;
    }
    this.selectedSlug = plan.slug;
    if (!plan.is_free && !this.demo && !this.cardForm) {
      this.mountCard();
    }
  }

  submit(): void {
    const plan = this.selected;
    if (!plan) {
      return;
    }
    this.submitting = true;
    const paymentMethod$: Observable<string | null> = this.needsCard && this.cardForm ? this.cardForm.confirm() : of(null);
    paymentMethod$
      .pipe(switchMap((method) => this.billing.subscribe(this.context, plan.slug, this.interval, method)))
      .subscribe({
        next: (result) => {
          this.submitting = false;
          this.completed.emit(result);
        },
        error: (e) => {
          this.submitting = false;
          this.toast.error(errorMessage(e), { title: 'No pudimos activar el plan' });
        },
      });
  }

  private mountCard(): void {
    this.cardLoading = true;
    this.cardError = null;
    this.billing
      .setupIntent(this.context)
      .pipe(
        // El contenedor #card aparece en cuanto hay un plan de pago elegido
        delay(0),
        switchMap((secret) => {
          const key = this.options.stripe_key;
          const host = this.cardHost?.nativeElement;
          if (!secret || !key || !host) {
            return throwError(() => new Error('No se pudo preparar el formulario de pago.'));
          }
          return this.stripe.mountCardForm(key, secret, host);
        }),
      )
      .subscribe({
        next: (form) => {
          this.cardForm = form;
          form.element.on('change', (event) => (this.cardComplete = event.complete));
          this.cardLoading = false;
        },
        error: (e) => {
          this.cardError = errorMessage(e);
          this.cardLoading = false;
        },
      });
  }

  private addDays(days: number): Date {
    const date = new Date();
    date.setDate(date.getDate() + days);
    return date;
  }
}
