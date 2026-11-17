import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { map, Observable, tap } from 'rxjs';
import { environment } from '../../environments/environment';
import { InboxItem, Paginated, PanelNotification } from '../models';
import { toParams } from '../utils/params';

export type NotificationPage = Paginated<PanelNotification> & { unread: number };

/**
 * Campana del menú superior y página /panel/notificaciones:
 * - Dueño, administradores y gerentes: solicitudes que les toca revisar.
 * - Quien pidió algo: si se aprobó o rechazó y por qué.
 * - Gerentes y empleados: avisos y noticias de la empresa (inbox / news).
 *
 * `unread` y `latest` los lee la campana. Se actualizan al entrar al panel,
 * al abrir la campana, al cambiar de vista y al volver a la pestaña
 * (ver CampanaComponent); sin WebSocket ni consultas periódicas.
 */
@Injectable({ providedIn: 'root' })
export class NotificacionService {
  private api = environment.apiUrl;

  unread = 0;
  /** Las más recientes, para el menú de la campana. */
  latest: PanelNotification[] = [];
  /** Avisos sin leer del usuario actual. */
  inboxUnread = 0;

  /** Última vez que se pidió la lista (ms), para no repetir en cada clic. */
  private lastRefresh = 0;

  constructor(private http: HttpClient) {}

  list(params: { unread?: boolean; page?: number; per_page?: number } = {}): Observable<NotificationPage> {
    return this.http
      .get<NotificationPage>(`${this.api}/panel-notifications`, {
        params: toParams({ unread: params.unread ? 1 : null, page: params.page, per_page: params.per_page }),
      })
      .pipe(tap((response) => (this.unread = response.unread)));
  }

  refreshLatest(): Observable<PanelNotification[]> {
    this.lastRefresh = Date.now();
    return this.list({ per_page: 8 }).pipe(
      map((response) => response.data),
      tap((items) => (this.latest = items)),
    );
  }

  /** Se marca sola al abrirla (sin "Procesando…"). */
  markRead(notification: PanelNotification): Observable<{ unread: number }> {
    return this.http
      .post<{ unread: number }>(`${this.api}/panel-notifications/${notification.id}/read`, {})
      .pipe(
        tap((response) => {
          this.unread = response.unread;
          this.markLocally((item) => item.id === notification.id);
        }),
      );
  }

  markAllRead(): Observable<unknown> {
    return this.http.post(`${this.api}/panel-notifications/read-all`, {}).pipe(
      tap(() => {
        this.unread = 0;
        this.markLocally(() => true);
      }),
    );
  }

  // ---------- Avisos y noticias de la empresa (antes AnnouncementService) ----------

  inbox(): Observable<InboxItem[]> {
    return this.http.get<Paginated<InboxItem>>(`${this.api}/notifications`).pipe(
      map((response) => response.data),
      tap((items) => (this.inboxUnread = items.filter((item) => !item.pivot?.read_at).length)),
    );
  }

  markInboxRead(id: number): Observable<unknown> {
    return this.http
      .post(`${this.api}/notifications/${id}/read`, {})
      .pipe(tap(() => (this.inboxUnread = Math.max(0, this.inboxUnread - 1))));
  }

  news(): Observable<InboxItem[]> {
    return this.http.get<InboxItem[]>(`${this.api}/news`);
  }

  /**
   * Refresca al navegar o volver a la pestaña, como máximo una vez cada
   * `minMs`, para que cambiar rápido de vista no dispare una petición por clic.
   */
  refreshIfStale(minMs = 30_000): void {
    if (Date.now() - this.lastRefresh < minMs) {
      return;
    }
    // Si falla (sin conexión), el siguiente cambio de vista lo vuelve a intentar
    this.refreshLatest().subscribe({ error: () => undefined });
  }

  private markLocally(match: (item: PanelNotification) => boolean): void {
    const now = new Date().toISOString();
    this.latest = this.latest.map((item) =>
      match(item) && !item.read_at ? { ...item, read_at: now } : item,
    );
  }
}

/** Icono, etiqueta y colores (Tailwind) de cada tipo de notificación. */
export const NOTIFICATION_STYLE: Record<
  PanelNotification['type'],
  { icon: string; tone: string; label: string }
> = {
  request_submitted: {
    icon: 'inbox',
    tone: 'bg-blue-50 text-blue-600 dark:bg-blue-950 dark:text-blue-400',
    label: 'Por revisar',
  },
  request_approved: {
    icon: 'check-circle',
    tone: 'bg-green-50 text-green-700 dark:bg-green-950 dark:text-green-400',
    label: 'Aprobada',
  },
  request_rejected: {
    icon: 'x-circle',
    tone: 'bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-400',
    label: 'Rechazada',
  },
  announcement: {
    icon: 'megaphone',
    tone: 'bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-400',
    label: 'Aviso',
  },
};
