import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Kiosk, KioskTheme } from '../models';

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

  /** Tema de la pantalla del kiosko web; la tablet lo aplica al reconectar (máximo 5 min). */
  setTheme(id: number, theme: KioskTheme): Observable<Kiosk> {
    return this.http.put<Kiosk>(`${this.api}/kiosks/${id}`, { theme });
  }

  /** Sus checadas se conservan; la tablet vuelve a pedir activación. */
  remove(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/kiosks/${id}`);
  }

  regenerateToken(id: number): Observable<{ token: string }> {
    return this.http.post<{ token: string }>(`${this.api}/kiosks/${id}/token`, {});
  }
}
