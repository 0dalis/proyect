import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Announcement, Paginated } from '../models';

export type Audience = 'all' | 'areas' | 'offices' | 'roles' | 'employees';

export interface NewAnnouncement {
  title: string;
  body: string;
  link_url: string | null;
  audience_type: Audience;
  audience_ids: (number | string)[] | null;
  show_on_kiosk: boolean;
  publish_at: string | null;
}

/** Avisos que envía la empresa. */
@Injectable({ providedIn: 'root' })
export class AvisoService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  /** Los más recientes (hasta 100): la vista pagina y calcula sus KPI con ellos. */
  sent(): Observable<Paginated<Announcement>> {
    return this.http.get<Paginated<Announcement>>(`${this.api}/announcements`, { params: { per_page: 100 } });
  }

  send(payload: NewAnnouncement): Observable<Announcement> {
    return this.http.post<Announcement>(`${this.api}/announcements`, payload);
  }
}
