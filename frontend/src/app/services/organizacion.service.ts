import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { Area, Holiday, Office, Shift } from '../models';
import { toParams } from '../utils/params';

export interface CompanyDay {
  id: number;
  date: string;
  mode: 'remote' | 'office';
  reason: string;
  /** null = toda la empresa */
  office_ids: number[] | null;
}

/** Oficinas (con geocerca y zona horaria), turnos, áreas y días festivos. */
@Injectable({ providedIn: 'root' })
export class OrganizacionService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  holidays(year: number): Observable<Holiday[]> {
    return this.http.get<Holiday[]>(`${this.api}/holidays`, { params: toParams({ year }) });
  }

  addHoliday(date: string, name: string): Observable<Holiday> {
    return this.http.post<Holiday>(`${this.api}/holidays`, { date, name });
  }

  /** Agrega los descansos obligatorios de la LFT que falten en el año. */
  loadOfficialHolidays(year: number): Observable<{ added: number; holidays: Holiday[] }> {
    return this.http.post<{ added: number; holidays: Holiday[] }>(`${this.api}/holidays/official`, {
      year,
    });
  }

  deleteHoliday(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/holidays/${id}`);
  }

  /** Días especiales: remote = todos en casa (p. ej. manifestación); office = los remotos a la oficina. */
  companyDays(from?: string): Observable<CompanyDay[]> {
    return this.http.get<CompanyDay[]>(`${this.api}/company-days`, { params: from ? { from } : {} });
  }

  addCompanyDay(day: { date: string; mode: CompanyDay['mode']; reason: string; office_ids: number[] }): Observable<CompanyDay> {
    return this.http.post<CompanyDay>(`${this.api}/company-days`, day);
  }

  deleteCompanyDay(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/company-days/${id}`);
  }

  offices(): Observable<Office[]> {
    return this.http.get<Office[]>(`${this.api}/offices`);
  }

  saveOffice(office: Partial<Office>): Observable<Office> {
    return office.id
      ? this.http.put<Office>(`${this.api}/offices/${office.id}`, office)
      : this.http.post<Office>(`${this.api}/offices`, office);
  }

  shifts(officeId?: number): Observable<Shift[]> {
    return this.http.get<Shift[]>(`${this.api}/shifts`, {
      params: toParams({ office_id: officeId }),
    });
  }

  saveShift(shift: Partial<Shift>): Observable<Shift> {
    return shift.id
      ? this.http.put<Shift>(`${this.api}/shifts/${shift.id}`, shift)
      : this.http.post<Shift>(`${this.api}/shifts`, shift);
  }

  deleteShift(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/shifts/${id}`);
  }

  areas(): Observable<Area[]> {
    return this.http.get<Area[]>(`${this.api}/areas`);
  }

  deleteArea(id: number): Observable<void> {
    return this.http.delete<void>(`${this.api}/areas/${id}`);
  }

  saveArea(area: { id?: number | null; name: string; color: string }): Observable<Area> {
    return area.id
      ? this.http.put<Area>(`${this.api}/areas/${area.id}`, area)
      : this.http.post<Area>(`${this.api}/areas`, area);
  }

  syncAreaManagers(areaId: number, employeeIds: number[]): Observable<Area> {
    return this.http.put<Area>(`${this.api}/areas/${areaId}/managers`, {
      employee_ids: employeeIds,
    });
  }
}
