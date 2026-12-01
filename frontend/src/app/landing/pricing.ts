import { Plan } from '../models';

export interface Quote {
  total: number;
  /** La empresa cabe en los empleados del plan (si no, sube de plan). */
  fits: boolean;
}

/** Meses que se cobran al pagar un año: uno es de regalo. */
export const YEARLY_BILLED_MONTHS = 11;

export function yearlyTotal(monthly: number): number {
  return monthly * YEARLY_BILLED_MONTHS;
}

/**
 * Precio mensual de un plan para cierto número de empleados: el del plan, si cabe.
 * Se cobra solo por empleados: las oficinas (geocerca) y los usuarios de la app no cuentan.
 */
export function quote(plan: Plan, employees: number): Quote {
  return {
    total: Number(plan.monthly_price),
    fits: employees <= plan.included_employees,
  };
}
