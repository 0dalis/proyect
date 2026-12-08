import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Subscription } from '../models';

export interface CompanySettings {
  name: string;
  employees_can_use_web: boolean;
  deduct_seventh_day: boolean;
  /** Meta de asistencia diaria (%) que marca el inicio. */
  attendance_goal: number;
  /** Color de la app móvil (#RRGGBB); null = índigo de AsistControl. */
  brand_color: string | null;
  /** Letras de los códigos de empleado (JASY-0005); el número no cambia. */
  employee_code_prefix: string;
}

export interface LogoResponse {
  message: string;
  logo_url: string | null;
}

/** Ajustes, logotipo y suscripción de la empresa. */
@Injectable({ providedIn: 'root' })
export class EmpresaService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  updateSettings(settings: Partial<CompanySettings>): Observable<Partial<CompanySettings>> {
    return this.http.patch<Partial<CompanySettings>>(`${this.api}/company/settings`, settings);
  }

  /** Logotipo de la marca del sidebar (solo el dueño lo sube). */
  uploadLogo(photo: File): Observable<LogoResponse> {
    const form = new FormData();
    form.append('photo', photo, photo.name);
    return this.http.post<LogoResponse>(`${this.api}/company/logo`, form);
  }

  removeLogo(): Observable<LogoResponse> {
    return this.http.delete<LogoResponse>(`${this.api}/company/logo`);
  }

  subscription(): Observable<Subscription> {
    return this.http.get<Subscription>(`${this.api}/company/subscription`);
  }
}
