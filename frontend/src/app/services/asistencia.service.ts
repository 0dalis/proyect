import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { AttendanceRecord, Paginated } from '../models';
import { QueryParams, toParams } from '../utils/params';

export interface PunchSummary {
  id: number;
  type_label: string;
  status_label: string;
  is_justified: boolean;
}

/** Checadas de app, kiosko y registros manuales. */
@Injectable({ providedIn: 'root' })
export class AsistenciaService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  list(params: QueryParams = {}): Observable<Paginated<AttendanceRecord>> {
    return this.http.get<Paginated<AttendanceRecord>>(`${this.api}/attendance`, {
      params: toParams({ per_page: 200, ...params }),
    });
  }

  // reason: motivo de la corrección (obligatorio para RH, opcional para el dueño)
  registerManual(employeeId: number, recordedAt: string, reason?: string | null): Observable<PunchSummary> {
    return this.http.post<PunchSummary>(`${this.api}/attendance/manual`, {
      employee_id: employeeId,
      recorded_at: recordedAt,
      reason,
    });
  }

  setJustified(id: number, isJustified: boolean, reason?: string | null): Observable<PunchSummary> {
    return this.http.patch<PunchSummary>(`${this.api}/attendance/${id}/justify`, { is_justified: isJustified, reason });
  }

  /** Corrige la hora (HH:mm) y el backend recalcula retardo y tiempo extra. */
  updateTime(id: number, time: string, reason?: string | null): Observable<PunchSummary> {
    return this.http.patch<PunchSummary>(`${this.api}/attendance/${id}`, { time, reason });
  }

  remove(id: number, reason?: string | null): Observable<void> {
    return this.http.delete<void>(`${this.api}/attendance/${id}`, { body: { reason } });
  }

  /** Falta sin checada: permiso de justificación aprobado para ese día. */
  justifyDay(employeeId: number, date: string, reason?: string | null): Observable<{ id: number }> {
    return this.http.post<{ id: number }>(`${this.api}/attendance/justify-day`, { employee_id: employeeId, date, reason });
  }

  unjustifyDay(requestId: number, reason?: string | null): Observable<void> {
    return this.http.delete<void>(`${this.api}/attendance/justify-day/${requestId}`, { body: { reason } });
  }
}
