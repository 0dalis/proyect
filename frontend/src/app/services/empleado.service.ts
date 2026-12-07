import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { first, forkJoin, map, Observable, switchMap, throwError, timeout, timer } from 'rxjs';
import { environment } from '../../environments/environment';
import {
  ActivityPage,
  Area,
  CredentialOrientation,
  Employee,
  EmployeeDetail,
  EmployeeStats,
  EmployeeUser,
  Office,
  Paginated,
  Shift,
  StatsPeriod,
} from '../models';
import { ImportRow } from '../utils/employee-import';

/** created: total · activated: ya organizados (filas completas) · pending: quedan por organizar. */
export interface ImportResult {
  created: number;
  activated: number;
  with_app: number;
  pending: number;
}
import { OrganizacionService } from './organizacion.service';
import { QueryParams, toParams } from '../utils/params';

/** Datos para organizar a un empleado importado. */
export interface OrganizeRow {
  id: number;
  office_id: number;
  shift_id: number;
  area_id: number;
  employment_type: 'permanent' | 'temporary';
  contract_ends_on: string | null;
  app_access: boolean;
  email: string | null;
  /** Antigüedad real y puesto (opcionales; vacíos no borran lo que vino en la carga). */
  hired_on: string | null;
  position: string | null;
}

export interface RemotePeriodPayload {
  starts_on: string;
  ends_on: string | null;
  weekdays: number[] | null;
  reason?: string;
}

/** Oficinas, turnos y áreas para los selectores de empleados. */
export interface Catalogos {
  offices: Office[];
  shifts: Shift[];
  areas: Area[];
}

/**
 * Empleados. `key` es el `public_id` cifrado del empleado, no el id numérico:
 * es lo que viaja en la URL /panel/empleados/... y en las rutas de la API.
 */
@Injectable({ providedIn: 'root' })
export class EmpleadoService {
  private api = environment.apiUrl;

  constructor(
    private http: HttpClient,
    private organizacionService: OrganizacionService,
  ) {}

  /** without_hired_on: activos sin fecha de ingreso (aviso para RH). */
  list(params: QueryParams = {}): Observable<Paginated<Employee> & { without_hired_on?: number }> {
    return this.http.get<Paginated<Employee> & { without_hired_on?: number }>(`${this.api}/employees`, {
      params: toParams({ per_page: 100, ...params }),
    });
  }

  /** Todos los activos, para selectores. */
  active(): Observable<Employee[]> {
    return this.list({ status: 'active', per_page: 500 }).pipe(map((page) => page.data));
  }

  detail(key: string): Observable<EmployeeDetail> {
    return this.http.get<EmployeeDetail>(`${this.api}/employees/${key}`);
  }

  create(payload: Record<string, unknown>): Observable<Employee> {
    return this.http.post<Employee>(`${this.api}/employees`, payload);
  }

  update(key: string, payload: Record<string, unknown>): Observable<Employee> {
    return this.http.put<Employee>(`${this.api}/employees/${key}`, payload);
  }

  /** Foto del empleado: se ve en su ficha y en la credencial PDF. */
  uploadPhoto(key: string, photo: File): Observable<{ message: string; photo_url: string | null }> {
    const form = new FormData();
    form.append('photo', photo, photo.name);
    return this.http.post<{ message: string; photo_url: string | null }>(`${this.api}/employees/${key}/photo`, form);
  }

  removePhoto(key: string): Observable<{ message: string; photo_url: string | null }> {
    return this.http.delete<{ message: string; photo_url: string | null }>(`${this.api}/employees/${key}/photo`);
  }

  stats(key: string, period: StatsPeriod, date: string): Observable<EmployeeStats> {
    return this.http.get<EmployeeStats>(`${this.api}/employees/${key}/stats`, { params: toParams({ period, date }) });
  }

  activity(key: string, page = 1, per_page?: number): Observable<ActivityPage> {
    return this.http.get<ActivityPage>(`${this.api}/employees/${key}/activity`, { params: toParams({ page, per_page }) });
  }

  /** PDF del reporte; lleva la foto del calendario si se pudo capturar. */
  report(key: string, period: StatsPeriod, date: string, calendarCapture: string | null): Observable<Blob> {
    return this.http.post(
      `${this.api}/employees/${key}/report.pdf`,
      { period, date, calendar_capture: calendarCapture },
      { responseType: 'blob' },
    );
  }

  addRemotePeriod(key: string, payload: RemotePeriodPayload): Observable<unknown> {
    return this.http.post(`${this.api}/employees/${key}/remote-periods`, payload);
  }

  deleteRemotePeriod(key: string, periodId: number): Observable<unknown> {
    return this.http.delete(`${this.api}/employees/${key}/remote-periods/${periodId}`);
  }

  /** Carga masiva: nombre, apellidos y sueldo. Quedan "sin organizar". */
  /** appAccess: da la app a quienes traigan correo y queden organizados. */
  importEmployees(rows: ImportRow[], appAccess = false): Observable<ImportResult> {
    return this.http.post<ImportResult>(`${this.api}/employees/import`, { rows, app_access: appAccess });
  }

  /** Empleados a los que falta oficina, turno, área o tipo. */
  pendingSetup(): Observable<{ count: number; employees: Employee[] }> {
    return this.http.get<{ count: number; employees: Employee[] }>(`${this.api}/employees/setup`);
  }

  organize(employees: OrganizeRow[]): Observable<{ organized: number; with_app: number; pending: number }> {
    return this.http.post<{ organized: number; with_app: number; pending: number }>(
      `${this.api}/employees/organize`,
      { employees },
    );
  }

  /**
   * Interruptor "Acceso a la app". Al activarlo, Laravel crea el usuario y le
   * envía al empleado el código de empresa y una contraseña temporal.
   */
  setAppAccess(key: string, enabled: boolean, email?: string): Observable<{ user: EmployeeUser | null }> {
    return this.http.put<{ user: EmployeeUser | null }>(`${this.api}/employees/${key}/app-access`, { enabled, email });
  }

  /** Nueva contraseña temporal por correo. */
  resendAppAccess(key: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/employees/${key}/app-access/resend`, {});
  }

  reissueBadge(key: string): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.api}/employees/${key}/badge`, {});
  }

  /** PDF de la credencial que arma el servidor. */
  badge(key: string, orientation: CredentialOrientation = 'horizontal'): Observable<Blob> {
    return this.http.get(`${this.api}/employees/${key}/badge.pdf`, {
      params: toParams({ orientation }),
      responseType: 'blob',
    });
  }

  /** PDF de la credencial armado con el frente y reverso capturados en pantalla. */
  renderBadge(
    key: string,
    captures: { front: string; back: string },
    orientation: CredentialOrientation,
  ): Observable<Blob> {
    return this.http.post(`${this.api}/employees/${key}/badge.pdf`, { ...captures, orientation }, { responseType: 'blob' });
  }

  /** Credenciales de varios empleados: el servidor las arma en la cola y responde de inmediato. */
  badges(ids: number[], orientation: CredentialOrientation = 'horizontal'): Observable<{ token: string; count: number }> {
    return this.http.post<{ token: string; count: number }>(`${this.api}/badges.pdf`, { employee_ids: ids, orientation });
  }

  /** Pregunta cada 2 s si ya está el PDF de `badges()` y lo descarga; se rinde a los 10 min. */
  badgesWhenReady(token: string): Observable<Blob> {
    return timer(1500, 2000).pipe(
      switchMap(() => this.http.get<{ status: 'pending' | 'ready' | 'failed' }>(`${this.api}/badges/${token}`)),
      first((state) => state.status !== 'pending'),
      timeout({ first: 10 * 60_000, with: () => throwError(() => new Error('Las credenciales siguen en proceso. Intenta de nuevo en unos minutos.')) }),
      switchMap((state) =>
        state.status === 'ready'
          ? this.http.get(`${this.api}/badges/${token}/download`, { responseType: 'blob' })
          : throwError(() => new Error('No se pudieron generar las credenciales. Intenta de nuevo.')),
      ),
    );
  }

  catalogos(): Observable<Catalogos> {
    return forkJoin({
      offices: this.organizacionService.offices(),
      shifts: this.organizacionService.shifts(),
      areas: this.organizacionService.areas(),
    });
  }
}
