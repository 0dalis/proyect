import type { CurrentUser } from './user.model';

export interface Plan {
  name: string;
  slug: string;
  description: string | null;
  monthly_price: string;
  included_employees: number;
  /** null = ilimitadas (solo sirven para la geocerca). */
  included_offices: number | null;
  features: string[] | null;
  /** Módulos del plan (payroll, bonuses, kiosks…). */
  modules: string[] | null;
  is_free: boolean;
  /** 11 mensualidades: un mes de regalo al pagar el año. */
  yearly_price: number;
  /** 0 en Free (no tiene prueba). */
  trial_days: number;
}

export type BillingInterval = 'month' | 'year';

/** Cupón de descuento validado ("¿Tienes un cupón?"). */
export interface CouponInfo {
  code: string;
  /** "30% de descuento durante 3 meses" */
  description: string;
  discount_type: 'percent' | 'amount';
  value: number;
  duration: 'once' | 'repeating' | 'forever';
  duration_in_months: number | null;
  /** Slugs de los planes donde aplica; null = todos los de pago. */
  plans: string[] | null;
}

/** Lo que necesita el modal de bienvenida o la pantalla de cambio de plan. */
export interface PlanOptions {
  company_name: string;
  accepted: boolean;
  legal_version: string;
  /** demo = sin Stripe configurado (solo desarrollo). */
  billing_mode: 'stripe' | 'demo';
  stripe_key: string | null;
  current_plan: string;
  plans: Plan[];
}

export interface ChoosePlanResult {
  status: 'trial' | 'active';
  trial_ends_at: string | null;
  /** Primer cobro: un día antes de que termine la prueba. */
  charge_on: string | null;
  plan: Plan;
  interval: BillingInterval | null;
  user: CurrentUser;
}

export interface Subscription {
  plan: {
    name: string;
    slug: string;
    monthly_price: string;
    yearly_price: number;
    is_free: boolean;
    modules: string[] | null;
  };
  billing_interval: BillingInterval | null;
  past_due_since: string | null;
  status: string;
  status_label: string;
  trial_ends_at: string | null;
  /** En prueba: día del primer cobro (un día antes de que termine). */
  first_charge_on: string | null;
  /** Próxima renovación (fin del periodo en Stripe). */
  renews_at: string | null;
  /** Renovación cancelada: el plan sigue hasta esta fecha y luego pasa a Free. */
  plan_ends_at: string | null;
  /** Pago vencido: día en que pasa a Free si no se resuelve. */
  downgrade_on: string | null;
  /** Motivos de cancelación: clave → texto. */
  cancel_reasons: Record<string, string>;
  /** hint: qué hacer al llegar al límite (subir de plan o pedir un plan a la medida). */
  usage: Record<'employees' | 'offices', { used: number; limit: number; locked?: number; hint: string }>;
  /** Empleados con app activa; su tope es el límite de empleados del plan. */
  app_users: number;
  monthly_price: number;
  payment_method: string | null;
  available_plans: {
    name: string;
    slug: string;
    monthly_price: string;
    included_employees: number;
    included_offices: number | null;
  }[];
}
