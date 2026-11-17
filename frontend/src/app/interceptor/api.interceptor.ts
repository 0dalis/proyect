import { HttpContextToken, HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, switchMap, throwError } from 'rxjs';
import { environment } from '../../environments/environment';
import { AuthService } from '../services/auth.service';
import { ToastService } from '../services/toast.service';

/** Mensaje para el usuario según el motivo del cierre de sesión. */
const REASONS: Record<string, string> = {
  expired: 'Tu sesión expiró. Vuelve a iniciar sesión.',
  session_expired: 'Tu sesión expiró por inactividad. Vuelve a iniciar sesión.',
  session_idle: 'Tu sesión se cerró por inactividad.',
  user_blocked: 'Tu acceso fue desactivado. Contacta a tu empresa.',
  company_inactive: 'La cuenta de tu empresa no está activa.',
  web_access_denied: 'Tu empresa solo permite usar la app móvil.',
  email_not_verified: 'Confirma tu correo para continuar.',
  company_deleted: 'Tu empresa pidió eliminar sus datos de AsistControl. El acceso está cerrado.',
  employee_locked:
    'Tu empresa superó el límite de empleados de su plan y tu acceso quedó en pausa. Contacta a tu empresa.',
};

/** Códigos de 403 que significan "tu sesión ya no puede seguir". */
const SESSION_ENDED_CODES = [
  'user_blocked',
  'company_inactive',
  'web_access_denied',
  'email_not_verified',
  'company_deleted',
  'employee_locked',
];

/** Marca una petición que ya se reintentó tras renovar el token CSRF. */
const CSRF_RETRIED = new HttpContextToken<boolean>(() => false);

/**
 * Único interceptor de la app. En las llamadas a /api:
 * - Envía la cookie de sesión (withCredentials) y marca la llamada como JSON
 *   y del canal web (X-Client: web), salvo las del kiosko (X-Kiosk-Token).
 * - 419 (token CSRF vencido): pide uno nuevo y reintenta una sola vez.
 * - 401, o 403 con código de sesión terminada: cierra la sesión local, avisa el
 *   motivo y lleva al login. Las del kiosko y las de /auth/ no cierran sesión.
 */
export const apiInterceptor: HttpInterceptorFn = (request, next) => {
  // Open-Meteo, Stripe, reCAPTCHA y cualquier otra URL salen sin cookies ni cabeceras propias
  if (!request.url.startsWith(`${environment.apiUrl}/`)) {
    return next(request);
  }

  const auth = inject(AuthService);
  const router = inject(Router);
  const toast = inject(ToastService);
  const isKiosk = request.headers.has('X-Kiosk-Token');

  const prepared = request.clone({
    withCredentials: true,
    setHeaders: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      ...(isKiosk ? {} : { 'X-Client': 'web' }),
    },
  });

  return next(prepared).pipe(
    catchError((error: unknown) => {
      if (!(error instanceof HttpErrorResponse)) {
        return throwError(() => error);
      }

      if (error.status === 419 && !request.context.get(CSRF_RETRIED)) {
        return auth.csrfCookie().pipe(
          switchMap(() => next(prepared.clone({ context: prepared.context.set(CSRF_RETRIED, true) }))),
        );
      }

      const isAuthCall = request.url.includes('/auth/');
      const code = error.error?.code as string | undefined;
      const sessionEnded =
        error.status === 401 || (error.status === 403 && !!code && SESSION_ENDED_CODES.includes(code));

      if (sessionEnded && auth.user && !isKiosk && !isAuthCall) {
        const reason = code ?? 'expired';
        auth.clear();
        toast.warning(REASONS[reason] ?? REASONS['expired'], { title: 'Sesión cerrada', duration: 7000 });
        router.navigate(['/login']);
      }

      return throwError(() => error);
    }),
  );
};
