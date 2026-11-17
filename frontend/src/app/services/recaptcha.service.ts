import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { catchError, from, map, Observable, of, shareReplay, switchMap } from 'rxjs';
import { environment } from '../../environments/environment';

interface Grecaptcha {
  ready(callback: () => void): void;
  execute(siteKey: string, options: { action: string }): Promise<string>;
}

declare global {
  interface Window {
    grecaptcha?: Grecaptcha;
  }
}

/** Acciones que Laravel valida (deben coincidir con new Recaptcha('...')). */
export type RecaptchaAction =
  | 'login'
  | 'register'
  | 'verify_email'
  | 'forgot_password'
  | 'reset_password'
  | 'contact';

/**
 * Google reCAPTCHA v3: invisible, sin casillas ni imágenes. Justo antes de
 * enviar el formulario pide un token para la acción y Laravel lo valida
 * con la clave secreta. Sin clave configurada (desarrollo) devuelve ''.
 */
@Injectable({ providedIn: 'root' })
export class RecaptchaService {
  private siteKey$: Observable<string | null> | null = null;
  private script: Promise<Grecaptcha> | null = null;

  constructor(private http: HttpClient) {}

  /** Carga el script por adelantado (al abrir el formulario) para no demorar el envío. */
  preload(): void {
    this.siteKey().subscribe((key) => {
      if (key) {
        this.load(key).catch(() => undefined);
      }
    });
  }

  token(action: RecaptchaAction): Observable<string> {
    return this.siteKey().pipe(
      switchMap((key) =>
        key ? from(this.load(key).then((g) => g.execute(key, { action }))) : of(''),
      ),
    );
  }

  /** Clave pública de GET /api/config; se pide una sola vez. */
  private siteKey(): Observable<string | null> {
    this.siteKey$ ??= this.http
      .get<{ recaptcha_site_key: string | null }>(`${environment.apiUrl}/config`)
      .pipe(
        map((config) => config.recaptcha_site_key),
        catchError(() => {
          this.siteKey$ = null;
          return of(null);
        }),
        shareReplay(1),
      );
    return this.siteKey$;
  }

  private load(siteKey: string): Promise<Grecaptcha> {
    this.script ??= new Promise<Grecaptcha>((resolve, reject) => {
      const done = () => window.grecaptcha!.ready(() => resolve(window.grecaptcha!));
      if (window.grecaptcha) {
        done();
        return;
      }
      const script = document.createElement('script');
      script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`;
      script.async = true;
      script.onload = done;
      script.onerror = () => {
        this.script = null;
        reject(new Error('No se pudo cargar reCAPTCHA.'));
      };
      document.head.appendChild(script);
    });
    return this.script;
  }
}
