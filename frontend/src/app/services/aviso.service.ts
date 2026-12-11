import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Announcement, Paginated } from '../models';
import { Period, rangeParams } from '../utils/period';

export type Audience = 'all' | 'areas' | 'offices' | 'roles' | 'employees';

export interface NewAnnouncement {
  title: string;
  body: string;
  link_url: string | null;
  audience_type: Audience;
  audience_ids: (number | string)[] | null;
  show_on_kiosk: boolean;
  publish_at: string | null;
  kiosk_until: string | null;
}

/** KPIs de todos los avisos (no dependen del filtro de fechas). */
export interface AnnouncementStats {
  sent_this_month: number;
  sent_last_month: number;
  /** % de lectura de los últimos avisos, del más viejo al más nuevo. */
  read_trend: number[];
  scheduled: number;
  read_rate: number | null;
}

/** Avisos que envía la empresa. */
@Injectable({ providedIn: 'root' })
export class AvisoService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  /** Creados en el periodo (hasta 100, la vista pagina) y los KPIs de todos. */
  sent(period: Period): Observable<Paginated<Announcement> & { stats: AnnouncementStats }> {
    return this.http.get<Paginated<Announcement> & { stats: AnnouncementStats }>(`${this.api}/announcements`, {
      params: { per_page: 100, ...rangeParams(period) },
    });
  }

  send(payload: NewAnnouncement): Observable<Announcement> {
    return this.http.post<Announcement>(`${this.api}/announcements`, payload);
  }
}
