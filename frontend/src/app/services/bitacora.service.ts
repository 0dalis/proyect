import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { ActivityPage } from '../models';
import { QueryParams, toParams } from '../utils/params';

export interface ActivityFilters extends QueryParams {
  from?: string;
  to?: string;
  action?: string;
  user_id?: number | null;
  employee_id?: number | null;
  scope?: 'all' | 'general' | 'employees';
  search?: string;
  page?: number;
  per_page?: number;
}

/** Bitácora de la empresa: quién hizo qué, sobre qué y cuándo. */
@Injectable({ providedIn: 'root' })
export class BitacoraService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  list(filters: ActivityFilters = {}): Observable<ActivityPage> {
    return this.http.get<ActivityPage>(`${this.api}/activity`, {
      params: toParams({ per_page: 50, ...filters }),
    });
  }

  /** CSV con los filtros aplicados. */
  download(filters: ActivityFilters = {}): Observable<Blob> {
    return this.http.get(`${this.api}/activity`, {
      params: toParams({ ...filters, format: 'csv' }),
      responseType: 'blob',
    });
  }
}
