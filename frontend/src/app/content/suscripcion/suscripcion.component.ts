import { CurrencyPipe, DatePipe, NgFor, NgIf, NgSwitch, NgSwitchCase } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ChoosePlanResult, PlanOptions, Subscription } from '../../models';
import { AuthService } from '../../services/auth.service';
import { BillingService } from '../../services/billing.service';
import { DialogService } from '../../services/dialog.service';
import { EmpresaService } from '../../services/empresa.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PlanCheckoutComponent } from '../shippets/plan-checkout/plan-checkout.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

interface UsageItem {
  label: string;
  used: number;
  limit: number;
  /** Qué hacer al llegar al límite (del backend). */
  hint?: string;
}

/** Plan actual, uso, mensualidad estimada y cambio de plan (solo el dueño). */
@Component({
  selector: 'app-suscripcion',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    NgSwitch,
    NgSwitchCase,
    CurrencyPipe,
    DatePipe,
    RouterLink,
    HelpTipComponent,
    ModalComponent,
    PageHeaderComponent,
    PlanCheckoutComponent,
    SkeletonComponent,
  ],
  templateUrl: './suscripcion.component.html',
  styleUrl: './suscripcion.component.css',
})
export class SuscripcionComponent implements OnInit {
  loading = true;
  sub: Subscription | null = null;
  usage: UsageItem[] = [];
  /** Opciones para cambiar de plan (solo el dueño, al abrir la sección). */
  planOptions: PlanOptions | null = null;
  changingPlan = false;
  /** Modal de cancelar la renovación. */
  cancelOpen = false;
  cancelReason: string | null = null;
  cancelComment = '';

  constructor(
    public auth: AuthService,
    private empresaService: EmpresaService,
    private billingService: BillingService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.loadSubscription();
  }

  loadSubscription(): void {
    this.empresaService.subscription().subscribe({
      next: (sub) => {
        this.sub = sub;
        this.usage = [
          { label: 'Empleados activos', ...sub.usage.employees },
          // La app no tiene límite propio: el tope es el de empleados del plan
          { label: 'Empleados con app', used: sub.app_users, limit: sub.usage.employees.limit, hint: sub.usage.employees.hint },
        ];
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  openPlanChange(): void {
    this.changingPlan = true;
    const done = this.dialog.processing();
    this.billingService.options('billing').subscribe({
      next: (options) => {
        done();
        this.planOptions = options;
      },
      error: (e) => {
        done();
        this.changingPlan = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  planChanged(result: ChoosePlanResult): void {
    this.auth.replaceUser(result.user);
    this.changingPlan = false;
    this.planOptions = null;
    this.toast.success(`Tu empresa ya usa el plan ${result.plan.name}.`, { title: 'Plan actualizado' });
    this.loadSubscription();
  }

  /** Qué mensaje del periodo mostrar; null mientras no hay fecha de renovación (aún sin sincronizar con Stripe). */
  get periodState(): 'free' | 'past_due' | 'canceled' | 'trial' | 'renews' | null {
    const s = this.sub;
    if (!s) return null;
    if (s.plan.is_free) return 'free';
    if (s.status === 'past_due') return 'past_due';
    if (s.plan_ends_at) return 'canceled';
    if (s.status === 'trial') return 'trial';
    return s.renews_at ? 'renews' : null;
  }

  get reasons(): { key: string; label: string }[] {
    return Object.entries(this.sub?.cancel_reasons ?? {}).map(([key, label]) => ({ key, label }));
  }

  openCancel(): void {
    this.cancelReason = null;
    this.cancelComment = '';
    this.cancelOpen = true;
  }

  confirmCancel(): void {
    const done = this.dialog.processing();
    this.billingService.cancelRenewal(this.cancelReason, this.cancelComment.trim() || null).subscribe({
      next: ({ user }) => {
        done();
        this.auth.replaceUser(user);
        this.cancelOpen = false;
        this.toast.success('Te enviamos la confirmación por correo. Puedes reactivarla antes de que termine tu periodo.', {
          title: 'Renovación cancelada',
        });
        this.loadSubscription();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  resumeRenewal(): void {
    const done = this.dialog.processing();
    this.billingService.resumeRenewal().subscribe({
      next: ({ user }) => {
        done();
        this.auth.replaceUser(user);
        this.toast.success('Tu plan se renovará como siempre.', { title: 'Renovación reactivada' });
        this.loadSubscription();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  percent(used: number, limit: number): number {
    return limit ? Math.min(100, Math.round((used / limit) * 100)) : 0;
  }

  barColor(item: UsageItem): string {
    const percent = this.percent(item.used, item.limit);
    return percent >= 90 ? 'bg-red-500' : percent >= 75 ? 'bg-amber-500' : 'bg-blue-600';
  }
}
