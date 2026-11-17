import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { ReportRow } from '../models';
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

  /** CSV del mismo reporte; el componente lo guarda con saveBlob. */
  downloadAttendance(period: Period, areaId: number | null): Observable<Blob> {
    return this.http.get(`${this.api}/reports/attendance`, {
      params: toParams({ ...period, area_id: areaId, format: 'csv' }),
      responseType: 'blob',
    });
  }
}
