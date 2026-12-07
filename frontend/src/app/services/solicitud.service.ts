import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { EmployeeRequest, Paginated } from '../models';
import { QueryParams, toParams } from '../utils/params';

export interface NewRequestPayload {
  type: string;
  starts_on: string;
  ends_on: string | null;
  expected_time: string | null;
  reason: string;
}

/** Solicitudes: justificaciones, llegadas tarde, salidas anticipadas, permisos y vacaciones. */
@Injectable({ providedIn: 'root' })
export class SolicitudService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  list(params: QueryParams = {}): Observable<Paginated<EmployeeRequest>> {
    return this.http.get<Paginated<EmployeeRequest>>(`${this.api}/requests`, {
      params: toParams({ per_page: 100, ...params }),
    });
  }

  /** Con adjunto (receta, comprobante) viaja como multipart. */
  create(payload: NewRequestPayload, attachment: File | null = null): Observable<EmployeeRequest> {
    if (!attachment) {
      return this.http.post<EmployeeRequest>(`${this.api}/requests`, payload);
    }
    const form = new FormData();
    for (const [key, value] of Object.entries(payload)) {
      if (value !== null) form.append(key, value);
    }
    form.append('attachment', attachment);
    return this.http.post<EmployeeRequest>(`${this.api}/requests`, form);
  }

  review(id: number, decision: 'approved' | 'rejected', notes?: string): Observable<EmployeeRequest> {
    return this.http.post<EmployeeRequest>(`${this.api}/requests/${id}/review`, { decision, notes });
  }
}
