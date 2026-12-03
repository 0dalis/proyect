import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable } from '@angular/core';
import {
  BehaviorSubject,
  catchError,
  finalize,
  map,
  Observable,
  of,
  shareReplay,
  switchMap,
  tap,
  throwError,
} from 'rxjs';
import { environment } from '../../environments/environment';
import { CurrentUser, RoleName } from '../models';
import { RecaptchaService } from './recaptcha.service';

export interface RegisterPayload {
  company_name: string;
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  accept_terms: boolean;
  /** Honeypot: siempre vacío para una persona. */
  website: string;
}

/** Estado del enlace de confirmación del correo. */
export type VerificationStatus = 'pending' | 'already_verified' | 'expired' | 'invalid' | 'verified';

export interface VerificationResult {
  status: VerificationStatus;
  message: string;
  /** Correo enmascarado (a***@empresa.com). */
  email: string | null;
}

export interface ResetPasswordPayload {
  token: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface FirstAccessPayload {
  password: string;
  password_confirmation: string;
  pin: string | null;
  pin_confirmation: string | null;
}

/**
 * Sesión del panel. La sesión vive en una cookie HttpOnly que emite Laravel
 * (Sanctum SPA): el navegador la envía sola y JavaScript no puede leerla.
 * Las peticiones que modifican datos llevan el token CSRF (cookie XSRF-TOKEN →
 * cabecera X-XSRF-TOKEN, lo hace HttpClient).
 *
 * `user` tiene el usuario actual; `user$` avisa cada vez que cambia.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private api = environment.apiUrl;

  user: CurrentUser | null = null;
  user$ = new BehaviorSubject<CurrentUser | null>(null);

  /** Ya se preguntó al servidor si hay sesión (evita repetir /me sin sesión). */
  private checked = false;
  private pending$: Observable<CurrentUser | null> | null = null;

  constructor(
    private http: HttpClient,
    private recaptcha: RecaptchaService,
  ) {}

  isAuthenticated(): boolean {
    return this.user !== null;
  }

  isOwner(): boolean {
    return this.user?.role === 'owner';
  }

  role(): RoleName | null {
    return this.user?.role ?? null;
  }

  can(permission: string): boolean {
    return this.user?.permissions?.includes(permission) ?? false;
  }

  hasRole(...roles: RoleName[]): boolean {
    const role = this.role();
    return role !== null && roles.includes(role);
  }

  /** El plan de la empresa incluye el módulo (lo decide el Super Admin). */
  moduleEnabled(module: string): boolean {
    return this.user?.company?.modules?.includes(module) ?? false;
  }

  /**
   * Pide a Laravel la cookie XSRF-TOKEN. HttpClient la copia en la cabecera
   * X-XSRF-TOKEN de cada POST/PUT/PATCH/DELETE.
   */
  csrfCookie(): Observable<unknown> {
    return this.http.get(environment.csrfCookieUrl, { responseType: 'text' });
  }

  login(email: string, password: string): Observable<CurrentUser> {
    return this.recaptcha.token('login').pipe(
      switchMap((token) =>
        this.csrfCookie().pipe(
          switchMap(() =>
            this.http.post(`${this.api}/auth/login`, {
              email,
              password,
              client: 'web',
              recaptcha_token: token,
            }),
          ),
        ),
      ),
      switchMap(() => this.confirmPanelAccess()),
    );
  }

  /** "Continuar con Google": `credential` es el token que Google firmó en el navegador. */
  loginWithGoogle(credential: string): Observable<CurrentUser> {
    return this.csrfCookie().pipe(
      switchMap(() => this.http.post(`${this.api}/auth/login/google`, { credential })),
      switchMap(() => this.confirmPanelAccess()),
    );
  }

  /** Confirma que el usuario puede usar el panel web (el dueño puede limitarlo a la app). */
  private confirmPanelAccess(): Observable<CurrentUser> {
    return this.refreshUser().pipe(
      catchError((error) =>
        this.logout().pipe(
          catchError(() => of(null)),
          switchMap(() => throwError(() => error)),
        ),
      ),
    );
  }

  /** Devuelve el usuario si hay una sesión válida; null si no. */
  loadUser(): Observable<CurrentUser | null> {
    if (this.user) {
      return of(this.user);
    }
    if (this.checked) {
      return of(null);
    }
    // Si /me ya va en camino (lo lanzó la landing), los guards esperan esa misma petición
    this.pending$ ??= this.refreshUser().pipe(
      catchError((error) => {
        this.checked = true;
        if (!(error instanceof HttpErrorResponse) || error.status !== 401) {
          this.setUser(null);
        }
        return of(null);
      }),
      finalize(() => (this.pending$ = null)),
      shareReplay(1),
    );
    return this.pending$;
  }

  refreshUser(): Observable<CurrentUser> {
    return this.http.get<CurrentUser | { data: CurrentUser }>(`${this.api}/me`).pipe(
      map((response) => this.normalize(response)),
      tap((user) => {
        this.checked = true;
        this.setUser(user);
      }),
    );
  }

  updateCompany(changes: Partial<CurrentUser['company']>): void {
    if (this.user) {
      this.setUser({ ...this.user, company: { ...this.user.company, ...changes } });
    }
  }

  /** Tras editar "Mi perfil" o terminar el onboarding: el usuario nuevo en todo el panel. */
  replaceUser(user: CurrentUser): void {
    this.setUser(user);
  }

  /** Foto de la cuenta: se ve al instante en la barra superior. */
  updateAvatar(url: string | null): void {
    if (this.user) {
      this.setUser({ ...this.user, avatar_url: url });
    }
  }

  /** Cierra la sesión en Laravel y la olvida aquí, aunque el servidor falle. */
  logout(): Observable<unknown> {
    return this.http.post(`${this.api}/auth/logout`, {}).pipe(
      tap({ next: () => this.clear(), error: () => this.clear() }),
    );
  }

  register(payload: RegisterPayload): Observable<{ message: string }> {
    return this.recaptcha.token('register').pipe(
      switchMap((token) =>
        this.csrfCookie().pipe(
          switchMap(() =>
            this.http.post<{ message: string }>(`${this.api}/auth/register`, {
              ...payload,
              recaptcha_token: token,
            }),
          ),
        ),
      ),
    );
  }

  /**
   * Enlace del correo de confirmación: `query` es la firma que puso Laravel
   * (expires y signature), tal cual llegó en la URL.
   */
  verificationStatus(id: string, hash: string, query: string): Observable<VerificationResult> {
    return this.http.get<VerificationResult>(`${this.api}/auth/email/verify/${id}/${hash}?${query}`);
  }

  confirmEmail(id: string, hash: string, query: string): Observable<VerificationResult> {
    return this.recaptcha.token('verify_email').pipe(
      switchMap((token) =>
        this.csrfCookie().pipe(
          switchMap(() =>
            this.http.post<VerificationResult>(
              `${this.api}/auth/email/verify/${id}/${hash}?${query}`,
              { recaptcha_token: token },
            ),
          ),
        ),
      ),
    );
  }

  resendVerification(email: string): Observable<{ message: string }> {
    return this.csrfCookie().pipe(
      switchMap(() => this.http.post<{ message: string }>(`${this.api}/auth/email/resend`, { email })),
    );
  }

  /** Olvidé mi contraseña: Laravel responde igual exista o no el correo. */
  forgotPassword(email: string): Observable<{ message: string }> {
    return this.recaptcha.token('forgot_password').pipe(
      switchMap((token) =>
        this.csrfCookie().pipe(
          switchMap(() =>
            this.http.post<{ message: string }>(`${this.api}/auth/password/forgot`, {
              email,
              recaptcha_token: token,
            }),
          ),
        ),
      ),
    );
  }

  resetPassword(payload: ResetPasswordPayload): Observable<{ message: string }> {
    return this.recaptcha.token('reset_password').pipe(
      switchMap((token) =>
        this.csrfCookie().pipe(
          switchMap(() =>
            this.http.post<{ message: string }>(`${this.api}/auth/password/reset`, {
              ...payload,
              recaptcha_token: token,
            }),
          ),
        ),
      ),
    );
  }

  /**
   * Primer acceso con contraseña temporal: nueva contraseña y PIN de 6 dígitos
   * (pin null si la cuenta no está ligada a un empleado). Deja el usuario nuevo.
   */
  firstAccess(payload: FirstAccessPayload): Observable<{ message: string; user: CurrentUser }> {
    return this.http
      .post<{ message: string; user: CurrentUser }>(`${this.api}/me/first-access`, payload)
      .pipe(tap((response) => this.setUser(response.user)));
  }

  /** Olvida la sesión local (el servidor ya la cerró o expiró). */
  clear(): void {
    this.checked = true;
    this.setUser(null);
  }

  private setUser(user: CurrentUser | null): void {
    this.user = user;
    this.user$.next(user);
  }

  /**
   * Acepta el usuario con o sin la envoltura "data" de Laravel y valida que
   * traiga lo mínimo que usa el panel, para no dejar la vista en blanco.
   */
  private normalize(response: CurrentUser | { data: CurrentUser }): CurrentUser {
    const user = 'data' in response ? response.data : response;
    if (!user || !Array.isArray(user.permissions) || !user.company) {
      throw new Error('Respuesta de usuario inválida');
    }
    return user;
  }
}
