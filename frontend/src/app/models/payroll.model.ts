import { Metrics } from './attendance.model';

export interface PayrollRow {
  employee: {
    id: number;
    employee_code: string;
    name: string;
    area: string | null;
    salary: number | null;
    salary_period: string | null;
    /** Para "Alta el 10 sep." / "Aún no ingresaba" / "Baja el 8 nov." (no vienen en periodos cerrados antiguos). */
    hired_on?: string | null;
    terminated_on?: string | null;
    employed_days?: number;
  };
  metrics: Metrics;
  base: number;
  /** Incluye el séptimo día proporcional si la empresa lo activó. */
  deductions: number;
  /** Parte de `deductions` del séptimo día (art. 69 LFT). Falta en periodos cerrados antes de v1. */
  seventh_day?: number;
  /** Arts. 67 y 68 LFT: 9 h a la semana al doble, el resto al triple. */
  overtime: { double_hours: number; triple_hours: number; amount: number };
  /** Festivo trabajado: doble adicional (art. 75 LFT). */
  holiday_pay: number;
  bonuses: PayrollConcept[];
  bonus_total: number;
  /** Prestaciones (vales, fondo de ahorro...). Faltan en periodos cerrados antes de v1. */
  benefits?: PayrollConcept[];
  benefit_total?: number;
  total: number;
}

/** Bono o prestación ganado en la pre-nómina. */
export interface PayrollConcept {
  rule_id: number;
  name: string;
  amount: number;
  /** Ventanas (semanas, quincenas, meses) ganadas dentro del rango. */
  windows?: number;
  benefit_type?: BenefitType | null;
}

export interface BonusCondition {
  metric: string;
  operator: string;
  value: number;
}

/** Escalón: si la métrica es <= max, se paga amount (o amount %). */
export interface BonusTier {
  max: number;
  amount: number;
}

export type BonusPeriod = 'weekly' | 'biweekly' | 'monthly';
export type BenefitType = 'food_vouchers' | 'savings_fund' | 'transport' | 'other';

/** Regla de bono (kind = bonus) o prestación (kind = benefit). */
export interface BonusRule {
  id: number;
  name: string;
  kind: 'bonus' | 'benefit';
  benefit_type: BenefitType | null;
  period: BonusPeriod;
  amount_type: 'fixed' | 'percent';
  amount: string;
  tier_metric: string | null;
  tiers: BonusTier[] | null;
  conditions: BonusCondition[];
  employee_ids: number[] | null;
  /** Bonos que hay que ganar en la misma ventana. */
  requires_rule_ids: number[] | null;
  visible_to_employees: boolean;
  is_active: boolean;
}

/** Avance del empleado en un bono (Mi mes). */
export interface BonusProgress {
  rule_id: number;
  name: string;
  period: BonusPeriod;
  window: { from: string; to: string };
  metric: string | null;
  metric_label: string | null;
  value: number | null;
  /** Máximo permitido para conservar el bono. */
  limit: number | null;
  amount_type: 'fixed' | 'percent';
  amount_now: number;
  amount_next: number | null;
  requires: string[];
  /** on_track: hoy lo gana · lost: ya no se puede · pending: aún no, pero puede. */
  status: 'on_track' | 'lost' | 'pending';
}

export interface PayrollTotals {
  employees?: number;
  base: number;
  deductions: number;
  overtime: number;
  holidays: number;
  bonuses: number;
  benefits?: number;
  total: number;
}

/** Pre-nómina cerrada: el cálculo quedó guardado y sus fechas no se modifican. */
export interface PayrollPeriod {
  id: number;
  name: string;
  starts_on: string;
  ends_on: string;
  closed_by_name: string | null;
  closed_at: string;
  totals: PayrollTotals;
  items_count?: number;
  rows?: PayrollRow[];
}
