import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { BillingInterval, ChoosePlanResult, CouponInfo, CurrentUser, PlanOptions } from '../models';

/**
 * onboarding = modal de bienvenida (primera vez del dueño).
 * billing    = cambiar de plan después (por ejemplo, tras bajar a Free).
 */
export type PlanContext = 'onboarding' | 'billing';

export interface DeleteCompanyPayload {
  password: string;
  reason: string;
  confirmation: string;
}

/** Planes, tarjeta (Stripe) y eliminación de la empresa. */
@Injectable({ providedIn: 'root' })
export class BillingService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  options(context: PlanContext): Observable<PlanOptions> {
    return this.http.get<PlanOptions>(
      `${this.api}/${context === 'onboarding' ? 'onboarding' : 'company/billing/plans'}`,
    );
  }

  /** Autoriza el uso, aviso de privacidad y términos (primer paso del onboarding). */
  accept(): Observable<{ accepted: boolean }> {
    return this.http.post<{ accepted: boolean }>(`${this.api}/onboarding/accept`, {
      authorize_use: true,
      accept_privacy: true,
      accept_terms: true,
    });
  }

  /** El plan sigue hasta el fin del periodo (o de la prueba) y luego pasa a Free; no se cobra más. */
  cancelRenewal(reason: string | null, comment: string | null): Observable<{ user: CurrentUser }> {
    return this.http.post<{ user: CurrentUser }>(`${this.api}/company/billing/cancel`, { reason, comment });
  }

  resumeRenewal(): Observable<{ user: CurrentUser }> {
    return this.http.post<{ user: CurrentUser }>(`${this.api}/company/billing/resume`, {});
  }

  setupIntent(context: PlanContext): Observable<string | null> {
    const path = context === 'onboarding' ? 'onboarding/setup-intent' : 'company/billing/setup-intent';
    return this.http
      .post<{ client_secret: string | null }>(`${this.api}/${path}`, {})
      .pipe(map((response) => response.client_secret));
  }

  subscribe(
    context: PlanContext,
    plan: string,
    interval: BillingInterval,
    paymentMethod: string | null,
    coupon: string | null = null,
  ): Observable<ChoosePlanResult> {
    const path = context === 'onboarding' ? 'onboarding/subscribe' : 'company/billing/subscribe';
    return this.http.post<ChoosePlanResult>(`${this.api}/${path}`, {
      plan,
      interval,
      payment_method: paymentMethod,
      coupon,
    });
  }

  /** Valida un cupón y dice su descuento (422 con el motivo si no se puede usar). */
  checkCoupon(context: PlanContext, code: string): Observable<CouponInfo> {
    const path = context === 'onboarding' ? 'onboarding/coupon' : 'company/billing/coupon';
    return this.http.post<CouponInfo>(`${this.api}/${path}`, { code });
  }

  /** "Eliminar perfil de empresa de AsistControl" (solo el dueño). */
  deleteCompany(payload: DeleteCompanyPayload): Observable<{ message: string; purge_after: string }> {
    return this.http.post<{ message: string; purge_after: string }>(`${this.api}/company/deletion`, payload);
  }
}
