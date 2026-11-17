import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { CurrentUser, MyProfile, MyProfileUpdate, MySummary } from '../models';

export interface PasswordPayload {
  current_password: string;
  password: string;
  password_confirmation: string;
}

export interface PinPayload {
  current_password: string;
  pin: string;
  pin_confirmation: string;
}

/** "Mi perfil": datos, foto, contraseña, PIN, sesiones y resumen de la jornada. */
@Injectable({ providedIn: 'root' })
export class PerfilService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  profile(): Observable<MyProfile> {
    return this.http.get<MyProfile>(`${this.api}/me/profile`);
  }

  /** Cambiar el correo exige la contraseña actual (es su usuario para entrar). */
  updateProfile(data: MyProfileUpdate): Observable<{ message: string; user: CurrentUser }> {
    return this.http.put<{ message: string; user: CurrentUser }>(`${this.api}/me/profile`, data);
  }

  /** Cierra los demás navegadores y los tokens de la app. */
  closeOtherSessions(current_password: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/me/sessions/close`, { current_password });
  }

  summary(): Observable<MySummary> {
    return this.http.get<MySummary>(`${this.api}/me/summary`);
  }

  /** Foto de la cuenta. Va en FormData: el navegador pone el boundary. */
  uploadAvatar(photo: File): Observable<{ message: string; user: CurrentUser }> {
    const form = new FormData();
    form.append('photo', photo, photo.name);
    return this.http.post<{ message: string; user: CurrentUser }>(`${this.api}/me/avatar`, form);
  }

  removeAvatar(): Observable<{ message: string; user: CurrentUser }> {
    return this.http.delete<{ message: string; user: CurrentUser }>(`${this.api}/me/avatar`);
  }

  updatePassword(data: PasswordPayload): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(`${this.api}/me/password`, data);
  }

  updatePin(data: PinPayload): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(`${this.api}/me/pin`, data);
  }
}
