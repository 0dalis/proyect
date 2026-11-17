import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../environments/environment';
import { AccessUser, Device, RoleName } from '../models';

export interface RoleRow {
  id: number;
  name: RoleName;
  label: string;
  editable: boolean;
  permissions: string[];
  locked: string[];
}

export interface RoleMatrix {
  roles: RoleRow[];
  catalog: { name: string; label: string }[];
}

export interface AccessChanges {
  blocked?: boolean;
  app_access?: boolean;
  web_access?: boolean;
}

/** Usuarios con acceso, roles, matriz de permisos y celulares registrados. */
@Injectable({ providedIn: 'root' })
export class UsuarioService {
  private api = environment.apiUrl;

  constructor(private http: HttpClient) {}

  users(): Observable<AccessUser[]> {
    return this.http.get<AccessUser[]>(`${this.api}/users`);
  }

  updateRoles(userId: number, roles: string[]): Observable<{ roles: string[] }> {
    return this.http.put<{ roles: string[] }>(`${this.api}/users/${userId}/roles`, { roles });
  }

  updateAccess(userId: number, changes: AccessChanges): Observable<unknown> {
    return this.http.patch(`${this.api}/users/${userId}/access`, changes);
  }

  roleMatrix(): Observable<RoleMatrix> {
    return this.http.get<RoleMatrix>(`${this.api}/roles`);
  }

  updateRolePermissions(role: RoleName, permissions: string[]): Observable<{ permissions: string[] }> {
    return this.http.put<{ permissions: string[] }>(`${this.api}/roles/${role}/permissions`, { permissions });
  }

  devices(): Observable<Device[]> {
    return this.http.get<Device[]>(`${this.api}/devices`);
  }

  approveDevice(id: number): Observable<Device> {
    return this.http.post<Device>(`${this.api}/devices/${id}/approve`, {});
  }

  revokeDevice(id: number): Observable<Device> {
    return this.http.post<Device>(`${this.api}/devices/${id}/revoke`, {});
  }
}
