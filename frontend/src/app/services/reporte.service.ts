import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { ReportRow, ScheduledReport, ScheduledReportList, ScheduledReportPayload } from '../models';
import { toParams } from '../utils/params';
import { Period } from '../utils/period';

/** Reporte de asistencia por empleado, en tabla o CSV. */
@Injectable({ providedIn: 'root' })
export class ReporteService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  attendance(period: Period, areaId: number | null): Observable<ReportRow[]> {
    return this.http
      .get<{ rows: ReportRow[] }>(`${this.api}/reports/attendance`, {
        params: toParams({ ...period, area_id: areaId }),
      })
      .pipe(map((response) => response.rows));
  }

  // --- Reportes programados (Plus y Premium) ---

  scheduled(): Observable<ScheduledReportList> {
    return this.http.get<ScheduledReportList>(`${this.api}/reports/scheduled`);
  }

  saveScheduled(payload: ScheduledReportPayload & { payroll_acknowledged?: boolean }, id?: number): Observable<ScheduledReport> {
    return id
      ? this.http.put<ScheduledReport>(`${this.api}/reports/scheduled/${id}`, payload)
      : this.http.post<ScheduledReport>(`${this.api}/reports/scheduled`, payload);
  }

  deleteScheduled(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/reports/scheduled/${id}`);
  }

  toggleScheduled(id: number): Observable<ScheduledReport> {
    return this.http.post<ScheduledReport>(`${this.api}/reports/scheduled/${id}/toggle`, {});
  }

  /** "Enviar ahora" con fecha de corte; skipNext omite el próximo envío automático. */
  sendScheduled(id: number, cutoff: string, skipNext: boolean): Observable<{ message: string; report: ScheduledReport }> {
    return this.http.post<{ message: string; report: ScheduledReport }>(`${this.api}/reports/scheduled/${id}/send`, {
      cutoff,
      skip_next: skipNext,
    });
  }

  testScheduled(id: number): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/reports/scheduled/${id}/test`, {});
  }

  /** CSV del mismo reporte; el componente lo guarda con saveBlob. */
  downloadAttendance(period: Period, areaId: number | null): Observable<Blob> {
    return this.http.get(`${this.api}/reports/attendance`, {
      params: toParams({ ...period, area_id: areaId, format: 'csv' }),
      responseType: 'blob',
    });
  }
}
