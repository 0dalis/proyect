import { CurrencyPipe, DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ChoosePlanResult, PlanOptions } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { BillingService } from '../../../services/billing.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { PlanCheckoutComponent } from '../../shippets/plan-checkout/plan-checkout.component';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';

type Step = 'terms' | 'plan' | 'done';

/**
 * Primera vez del dueño. No se puede cerrar: hasta terminar, el panel solo
 * muestra este modal (y Laravel solo acepta las rutas de onboarding).
 * 1. Autoriza el uso y confirma que leyó el aviso de privacidad y los términos.
 * 2. Elige plan (mensual o anual) y registra su tarjeta en Stripe.
 * 3. Confirmación: prueba iniciada y fecha del primer cobro (o Free sin prueba).
 */
@Component({
  selector: 'app-onboarding',
  standalone: true,
  imports: [NgClass, NgIf, NgFor, ReactiveFormsModule, RouterLink, CurrencyPipe, DatePipe, PlanCheckoutComponent, SkeletonComponent],
  templateUrl: './onboarding.component.html',
  styleUrl: './onboarding.component.css',
})
export class OnboardingComponent implements OnInit {
  options: PlanOptions | null = null;
  step: Step = 'terms';
  accepting = false;
  result: ChoosePlanResult | null = null;
  termsForm!: FormGroup;

  steps: { key: Step; label: string }[] = [
    { key: 'terms', label: 'Términos' },
    { key: 'plan', label: 'Plan y pago' },
    { key: 'done', label: 'Listo' },
  ];

  constructor(
    private fb: FormBuilder,
    private billing: BillingService,
    private auth: AuthService,
    private router: Router,
    private toast: ToastService,
  ) {}

  get stepIndex(): number {
    return this.steps.findIndex((s) => s.key === this.step);
  }

  get ownerName(): string {
    return this.auth.user?.name.split(' ')[0] ?? '';
  }

  ngOnInit(): void {
    this.termsForm = this.fb.group({
      authorize_use: [false, Validators.requiredTrue],
      accept_privacy: [false, Validators.requiredTrue],
      accept_terms: [false, Validators.requiredTrue],
    });
    this.loadOptions();
  }

  loadOptions(): void {
    this.billing.options('onboarding').subscribe({
      next: (options) => {
        this.options = options;
        if (options.accepted) {
          this.step = 'plan';
        }
      },
      error: (e) => this.toast.error(errorMessage(e), { title: 'No pudimos cargar los planes' }),
    });
  }

  accept(): void {
    this.accepting = true;
    this.billing.accept().subscribe({
      next: () => {
        this.accepting = false;
        this.step = 'plan';
      },
      error: (e) => {
        this.accepting = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  finished(result: ChoosePlanResult): void {
    this.result = result;
    this.step = 'done';
  }

  /** Cierra el modal: el usuario ya no está en onboarding y el panel se muestra completo. */
  start(): void {
    this.auth.replaceUser(this.result!.user);
    this.router.navigate(['/panel']);
  }

  price(result: ChoosePlanResult): number {
    return result.interval === 'year' ? result.plan.yearly_price : Number(result.plan.monthly_price);
  }

  logout(): void {
    const go = () => this.router.navigate(['/login']);
    this.auth.logout().subscribe({ next: go, error: go });
  }
}
