import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { catchError, Observable, shareReplay, switchMap, throwError } from 'rxjs';
import { environment } from '../../environments/environment';
import { Plan, Testimonials } from '../models';
import { RecaptchaService } from './recaptcha.service';

export interface PublicConfig {
  recaptcha_site_key: string | null;
  /** ID de cliente OAuth para "Continuar con Google"; null = botón oculto. */
  google_client_id: string | null;
  support_email: string;
  legal_version: string;
  /** WhatsApp de ventas (solo dígitos); null si no está configurado. */
  whatsapp_number: string | null;
}

export interface ContactRequest {
  name: string;
  phone: string;
  email?: string;
  company?: string;
  employees?: number;
  offices?: number;
  message?: string;
  /** Campo trampa para bots: una persona nunca lo ve ni lo llena. */
  website?: string;
}

/** Datos de la valoración final (enlace único del último correo). */
export interface FeedbackInfo {
  company_name: string;
  submitted: boolean;
}

/**
 * Llamadas públicas, sin sesión: configuración, planes y opiniones de la
 * landing, formulario de contacto y valoración final.
 */
@Injectable({ providedIn: 'root' })
export class PublicoService {
  private api = environment.apiUrl;
  private config$: Observable<PublicConfig> | null = null;

  constructor(
    private http: HttpClient,
    private recaptcha: RecaptchaService,
  ) {}

  /** GET /config: se pide una sola vez (si falla, se reintenta la próxima). */
  config(): Observable<PublicConfig> {
    this.config$ ??= this.http.get<PublicConfig>(`${this.api}/config`).pipe(
      catchError((error) => {
        this.config$ = null;
        return throwError(() => error);
      }),
      shareReplay(1),
    );
    return this.config$;
  }

  plans(): Observable<Plan[]> {
    return this.http.get<Plan[]>(`${this.api}/plans`);
  }

  testimonials(): Observable<Testimonials> {
    return this.http.get<Testimonials>(`${this.api}/testimonials`);
  }

  /** Formulario "¿Tienes dudas?" de la landing (con reCAPTCHA). */
  contact(data: ContactRequest): Observable<{ message: string }> {
    return this.recaptcha
      .token('contact')
      .pipe(
        switchMap((recaptcha_token) =>
          this.http.post<{ message: string }>(`${this.api}/contact`, { ...data, recaptcha_token }),
        ),
      );
  }

  feedback(token: string): Observable<FeedbackInfo> {
    return this.http.get<FeedbackInfo>(`${this.api}/feedback/${token}`);
  }

  sendFeedback(token: string, rating: number, comment: string | null): Observable<unknown> {
    return this.http.post(`${this.api}/feedback/${token}`, { rating, comment });
  }
}
