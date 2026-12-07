import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { KioskInfo, PunchResult } from '../models';

const TOKEN_KEY = 'asist.kiosk-token';
/** Nombre del kiosko activado, para decir cuál se detectó al abrir antes de validarlo. */
const NAME_KEY = 'asist.kiosk-name';

/** "Consultar mi asistencia" en el kiosko (últimos 14 días). */
export interface KioskAttendance {
  employee: { name: string; employee_code: string };
  from: string;
  late_count: number;
  days: {
    date: string;
    check_in: string | null;
    check_out: string | null;
    status: string | null;
    status_label: string | null;
    minutes_late: number;
    is_justified: boolean;
  }[];
}

export interface KioskNews {
  id: number;
  title: string;
  body: string;
  created_at: string;
}

/**
 * API de la pantalla del kiosko. Se autentica con su propio token
 * (cabecera X-Kiosk-Token), no con la sesión de un usuario.
 */
@Injectable({ providedIn: 'root' })
export class KioskoTerminalService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  storedToken(): string | null {
    try {
      return localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  }

  storedName(): string | null {
    try {
      return localStorage.getItem(NAME_KEY);
    } catch {
      return null;
    }
  }

  saveToken(token: string, name: string): void {
    try {
      localStorage.setItem(TOKEN_KEY, token);
      localStorage.setItem(NAME_KEY, name);
    } catch {
      // Sin almacenamiento: habrá que activar de nuevo al recargar
    }
  }

  forgetToken(): void {
    try {
      localStorage.removeItem(TOKEN_KEY);
      localStorage.removeItem(NAME_KEY);
    } catch {
      // nada que limpiar
    }
  }

  /** El kiosko también manda el token CSRF en sus checadas (mismo origen que el panel). */
  prepare(): Observable<unknown> {
    return this.http.get(environment.csrfCookieUrl, { responseType: 'text' });
  }

  me(token: string): Observable<KioskInfo> {
    return this.http.get<KioskInfo>(`${this.api}/kiosk/me`, { headers: this.headers(token) });
  }

  news(token: string): Observable<KioskNews[]> {
    return this.http.get<KioskNews[]>(`${this.api}/kiosk/news`, { headers: this.headers(token) });
  }

  punch(token: string, payload: Record<string, string | boolean | null>): Observable<PunchResult> {
    return this.http.post<PunchResult>(`${this.api}/kiosk/punch`, payload, { headers: this.headers(token) });
  }

  myAttendance(token: string, payload: Record<string, string>): Observable<KioskAttendance> {
    return this.http.post<KioskAttendance>(`${this.api}/kiosk/my-attendance`, payload, {
      headers: this.headers(token),
    });
  }

  private headers(token: string): HttpHeaders {
    return new HttpHeaders({ 'X-Kiosk-Token': token });
  }
}
