import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Paginated } from '../models';
import { Period, rangeParams } from '../utils/period';
import { Audience } from './aviso.service';

export interface CompanyEvent {
  id: number;
  title: string;
  description: string | null;
  location: string | null;
  image_url: string | null;
  starts_at: string;
  ends_at: string | null;
  audience_type: Audience;
  invitees_count: number;
  going_count: number;
  not_going_count: number;
}

export interface EventInvitee {
  id: number;
  name: string;
  employee_code: string;
  /** null = sin responder */
  response: 'going' | 'not_going' | null;
  reason: string | null;
  responded_at: string | null;
}

/** Eventos y capacitaciones: RH los crea; los invitados confirman en la app. */
@Injectable({ providedIn: 'root' })
export class EventoService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  /** Los del periodo por fecha del evento (hasta 100): la vista los separa en Próximos/Pasados y pagina. */
  list(period: Period): Observable<Paginated<CompanyEvent>> {
    return this.http.get<Paginated<CompanyEvent>>(`${this.api}/events`, { params: { per_page: 100, ...rangeParams(period) } });
  }

  show(id: number): Observable<CompanyEvent & { invitees: EventInvitee[] }> {
    return this.http.get<CompanyEvent & { invitees: EventInvitee[] }>(`${this.api}/events/${id}`);
  }

  /** FormData: lleva la imagen opcional. */
  create(data: FormData): Observable<CompanyEvent & { invitees_count: number }> {
    return this.http.post<CompanyEvent & { invitees_count: number }>(`${this.api}/events`, data);
  }

  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/events/${id}`);
  }
}
