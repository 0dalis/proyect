import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Kiosk } from '../models';

/** Alta de kioskos desde el panel (no confundir con la pantalla del kiosko). */
@Injectable({ providedIn: 'root' })
export class KioskoService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  list(): Observable<Kiosk[]> {
    return this.http.get<Kiosk[]>(`${this.api}/kiosks`);
  }

  create(name: string, officeId: number): Observable<Kiosk> {
    return this.http.post<Kiosk>(`${this.api}/kiosks`, { name, office_id: officeId });
  }

  setActive(id: number, isActive: boolean): Observable<Kiosk> {
    return this.http.put<Kiosk>(`${this.api}/kiosks/${id}`, { is_active: isActive });
  }

  regenerateToken(id: number): Observable<{ token: string }> {
    return this.http.post<{ token: string }>(`${this.api}/kiosks/${id}/token`, {});
  }
}
