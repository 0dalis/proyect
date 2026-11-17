import { NgIf } from '@angular/common';
import { Component } from '@angular/core';
import { AuthService } from '../../services/auth.service';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { DispositivosComponent } from './dispositivos/dispositivos.component';
import { ListaUsuariosComponent } from './lista-usuarios/lista-usuarios.component';
import { PermisosComponent } from './permisos/permisos.component';

/** Usuarios y roles: cada sección (usuarios, celulares y permisos) es un componente hijo. */
@Component({
  selector: 'app-usuarios',
  standalone: true,
  imports: [NgIf, PageHeaderComponent, ListaUsuariosComponent, DispositivosComponent, PermisosComponent],
  templateUrl: './usuarios.component.html',
  styleUrl: './usuarios.component.css',
})
export class UsuariosComponent {
  constructor(public auth: AuthService) {}
}
