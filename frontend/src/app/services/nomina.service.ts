import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { BonusProgress, BonusRule, PayrollPeriod, PayrollRow, PayrollTotals } from '../models';
import { toParams } from '../utils/params';
import { Period } from '../utils/period';

export interface PayrollResponse {
  rows: PayrollRow[];
  totals: PayrollTotals;
  bonuses_enabled: boolean;
  /** Periodos cerrados que se cruzan con el rango consultado. */
  closed_periods: Pick<PayrollPeriod, 'id' | 'name' | 'starts_on' | 'ends_on'>[];
  /** Inicio real del cálculo: si la empresa empezó dentro del periodo, ese día. */
  from: string;
  company_started_on: string;
  /** El periodo termina antes de que existiera la empresa: todo en ceros. */
  before_start: boolean;
  /** Empleados sin oficina, turno o área (carga masiva): no entran hasta organizarlos. */
  pending_setup: number;
}

export interface BonusRuleCatalog {
  rules: BonusRule[];
  metrics: Record<string, string>;
  operators: string[];
  periods: Record<string, string>;
  benefit_types: Record<string, string>;
  /** Tope mensual aproximado de vales que no integra al IMSS (40 % de la UMA diaria × 30.4). */
  food_vouchers_monthly_cap: number;
  settings: { deduct_seventh_day: boolean };
}

/** Pre-nómina y reglas de bonos. */
@Injectable({ providedIn: 'root' })
export class NominaService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  calculate(period: Period): Observable<PayrollResponse> {
    return this.http.get<PayrollResponse>(`${this.api}/payroll`, { params: toParams({ ...period }) });
  }

  download(period: Period): Observable<Blob> {
    return this.http.get(`${this.api}/payroll`, {
      params: toParams({ ...period, format: 'csv' }),
      responseType: 'blob',
    });
  }

  periods(): Observable<PayrollPeriod[]> {
    return this.http.get<PayrollPeriod[]>(`${this.api}/payroll/periods`);
  }

  /** Guarda el cálculo y bloquea esas fechas. */
  closePeriod(period: Period, name?: string): Observable<PayrollPeriod> {
    return this.http.post<PayrollPeriod>(`${this.api}/payroll/periods`, { ...period, name: name || null });
  }

  closedPeriod(id: number): Observable<PayrollPeriod> {
    return this.http.get<PayrollPeriod>(`${this.api}/payroll/periods/${id}`);
  }

  downloadClosed(period: PayrollPeriod): Observable<Blob> {
    return this.http.get(`${this.api}/payroll/periods/${period.id}`, {
      params: toParams({ format: 'csv' }),
      responseType: 'blob',
    });
  }

  /** Solo el dueño. */
  reopen(id: number): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.api}/payroll/periods/${id}`);
  }

  bonusRules(): Observable<BonusRuleCatalog> {
    return this.http.get<BonusRuleCatalog>(`${this.api}/bonus-rules`);
  }

  saveBonusRule(rule: Record<string, unknown> & { id?: number | null }): Observable<BonusRule> {
    return rule.id
      ? this.http.put<BonusRule>(`${this.api}/bonus-rules/${rule.id}`, rule)
      : this.http.post<BonusRule>(`${this.api}/bonus-rules`, rule);
  }

  deleteBonusRule(id: number): Observable<unknown> {
    return this.http.delete(`${this.api}/bonus-rules/${id}`);
  }

  /** "Mi mes": cómo va el usuario en sus bonos visibles (cualquier rol). */
  bonusProgress(): Observable<{ rules: BonusProgress[] }> {
    return this.http.get<{ rules: BonusProgress[] }>(`${this.api}/me/bonus-progress`);
  }
}
