import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { map, Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { MyRating, RatingPayload } from '../models';

/** Días que se deja de preguntar si el usuario elige "Ahora no". */
export const RATING_SNOOZE_DAYS = 14;
const SNOOZE_KEY = 'asist.rating.snoozed_until';

/**
 * Calificación de AsistControl del dueño y los administradores (modal del panel).
 * `modalOpen` lo abre desde cualquier parte (menú del usuario en el topbar).
 */
@Injectable({ providedIn: 'root' })
export class RatingService {
  private api = environment.apiUrl;

  modalOpen = false;

  constructor(private http: HttpClient) {}

  mine(): Observable<MyRating | null> {
    return this.http.get<{ rating: MyRating | null }>(`${this.api}/rating`).pipe(map((r) => r.rating));
  }

  save(payload: RatingPayload): Observable<{ message: string; rating: MyRating }> {
    return this.http.put<{ message: string; rating: MyRating }>(`${this.api}/rating`, payload);
  }

  snooze(days = RATING_SNOOZE_DAYS): void {
    try {
      localStorage.setItem(SNOOZE_KEY, String(Date.now() + days * 86_400_000));
    } catch {
      // Sin almacenamiento local: se volverá a preguntar en la próxima visita
    }
  }

  isSnoozed(): boolean {
    try {
      return Number(localStorage.getItem(SNOOZE_KEY) ?? 0) > Date.now();
    } catch {
      return false;
    }
  }
}
