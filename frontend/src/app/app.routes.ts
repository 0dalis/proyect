import { Routes } from '@angular/router';
import { accessGuard } from './guard/access.guard';
import { authGuard } from './guard/auth.guard';
import { guestGuard } from './guard/guest.guard';

/**
 * Todas las rutas de la aplicación (carga lazy). En el panel, `data.access`
 * dice quién puede entrar; el menú lateral usa las mismas reglas.
 */
export const routes: Routes = [
  {
    path: '',
    loadComponent: () => import('./landing/landing.component').then((m) => m.LandingComponent),
  },
  {
    path: 'registro',
    title: 'Crear cuenta',
    canActivate: [guestGuard],
    data: { mode: 'registro' },
    // Login y registro comparten pantalla (panel deslizante)
    loadComponent: () => import('./acceso/acceso.component').then((m) => m.AccesoComponent),
  },
  {
    path: 'login',
    title: 'Iniciar sesión',
    canActivate: [guestGuard],
    data: { mode: 'login' },
    // Login y registro comparten pantalla (panel deslizante)
    loadComponent: () => import('./acceso/acceso.component').then((m) => m.AccesoComponent),
  },
  {
    path: 'olvide-contrasena',
    title: 'Recuperar contraseña',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./olvide-contrasena/olvide-contrasena.component').then(
        (m) => m.OlvideContrasenaComponent,
      ),
  },
  {
    // Enlace del correo "Restablece tu contraseña"
    path: 'restablecer-contrasena',
    title: 'Restablecer contraseña',
    loadComponent: () =>
      import('./restablecer-contrasena/restablecer-contrasena.component').then(
        (m) => m.RestablecerContrasenaComponent,
      ),
  },
  {
    // Enlace del correo de confirmación (firmado por Laravel)
    path: 'verificar-cuenta/:id/:hash',
    title: 'Confirmar cuenta',
    loadComponent: () =>
      import('./verificar-cuenta/verificar-cuenta.component').then(
        (m) => m.VerificarCuentaComponent,
      ),
  },
  {
    // Enlace único del último correo, tras eliminar los datos de una empresa
    path: 'valoracion/:token',
    title: 'Valora AsistControl',
    loadComponent: () =>
      import('./valoracion/valoracion.component').then((m) => m.ValoracionComponent),
  },
  {
    path: 'kiosko',
    title: 'Kiosko',
    loadComponent: () => import('./kiosko/kiosko.component').then((m) => m.KioskoComponent),
  },
  {
    path: 'legal',
    loadComponent: () => import('./legal/legal.component').then((m) => m.LegalComponent),
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'terminos' },
      {
        path: 'terminos',
        title: 'Términos de uso',
        loadComponent: () =>
          import('./legal/terminos/terminos.component').then((m) => m.TerminosComponent),
      },
      {
        path: 'privacidad',
        title: 'Aviso de privacidad',
        loadComponent: () =>
          import('./legal/privacidad/privacidad.component').then((m) => m.PrivacidadComponent),
      },
      {
        path: 'cookies',
        title: 'Política de cookies',
        loadComponent: () =>
          import('./legal/cookies/cookies.component').then((m) => m.CookiesComponent),
      },
    ],
  },
  {
    path: 'panel',
    canActivate: [authGuard],
    canActivateChild: [authGuard],
    loadComponent: () => import('./content/panel/panel.component').then((m) => m.PanelComponent),
    children: [
      {
        path: '',
        title: 'Inicio',
        loadComponent: () =>
          import('./content/inicio/inicio.component').then((m) => m.InicioComponent),
      },
      {
        path: 'perfil',
        title: 'Mi perfil',
        loadComponent: () =>
          import('./content/perfil/perfil.component').then((m) => m.PerfilComponent),
      },
      {
        path: 'notificaciones',
        title: 'Notificaciones',
        loadComponent: () =>
          import('./content/notificaciones/notificaciones.component').then(
            (m) => m.NotificacionesComponent,
          ),
      },
      {
        path: 'solicitudes',
        title: 'Solicitudes',
        loadComponent: () =>
          import('./content/solicitudes/solicitudes.component').then((m) => m.SolicitudesComponent),
      },
      {
        path: 'empleados',
        title: 'Empleados',
        canActivate: [accessGuard],
        data: { access: { permission: 'employees.view' } },
        loadComponent: () =>
          import('./content/empleados/empleados.component').then((m) => m.EmpleadosComponent),
      },
      {
        // Antes de empleados/:id para que "organizar" no se tome como id
        path: 'empleados/organizar',
        title: 'Organizar empleados',
        canActivate: [accessGuard],
        data: { access: { permission: 'employees.manage' } },
        loadComponent: () =>
          import('./content/organizar/organizar.component').then((m) => m.OrganizarComponent),
      },
      {
        path: 'empleados/:id',
        title: 'Detalle del empleado',
        canActivate: [accessGuard],
        data: { access: { permission: 'employees.view' } },
        loadComponent: () =>
          import('./content/empleado-detalle/empleado-detalle.component').then(
            (m) => m.EmpleadoDetalleComponent,
          ),
      },
      {
        path: 'bitacora',
        title: 'Bitácora',
        canActivate: [accessGuard],
        data: { access: { permission: 'audit.view', module: 'audit' } },
        loadComponent: () =>
          import('./content/bitacora/bitacora.component').then((m) => m.BitacoraComponent),
      },
      {
        path: 'asistencia',
        title: 'Asistencia',
        loadComponent: () =>
          import('./content/asistencia/asistencia.component').then((m) => m.AsistenciaComponent),
      },
      {
        path: 'reportes',
        title: 'Reportes',
        canActivate: [accessGuard],
        data: { access: { permission: 'reports.view', module: 'reports' } },
        loadComponent: () =>
          import('./content/reportes/reportes.component').then((m) => m.ReportesComponent),
      },
      {
        path: 'reportes/programados',
        title: 'Reportes programados',
        canActivate: [accessGuard],
        data: { access: { permission: 'reports.view', module: 'scheduled_reports', roles: ['owner', 'admin'] } },
        loadComponent: () =>
          import('./content/reportes-programados/reportes-programados.component').then((m) => m.ReportesProgramadosComponent),
      },
      {
        path: 'avisos',
        title: 'Enviar avisos',
        canActivate: [accessGuard],
        data: { access: { permission: 'announcements.send', module: 'announcements' } },
        loadComponent: () =>
          import('./content/avisos/avisos.component').then((m) => m.AvisosComponent),
      },
      {
        path: 'eventos',
        title: 'Eventos',
        canActivate: [accessGuard],
        data: { access: { permission: 'announcements.send', module: 'events' } },
        loadComponent: () =>
          import('./content/eventos/eventos.component').then((m) => m.EventosComponent),
      },
      {
        path: 'prenomina',
        title: 'Pre-nómina',
        canActivate: [accessGuard],
        data: { access: { permission: 'payroll.manage', module: 'payroll' } },
        loadComponent: () =>
          import('./content/prenomina/prenomina.component').then((m) => m.PrenominaComponent),
      },
      {
        path: 'bonos',
        title: 'Bonos',
        canActivate: [accessGuard],
        data: { access: { permission: 'bonuses.manage', module: 'bonuses' } },
        loadComponent: () =>
          import('./content/bonos/bonos.component').then((m) => m.BonosComponent),
      },
      {
        path: 'oficinas',
        title: 'Oficinas y geocerca',
        canActivate: [accessGuard],
        data: { access: { permission: 'organization.manage' } },
        loadComponent: () =>
          import('./content/oficinas/oficinas.component').then((m) => m.OficinasComponent),
      },
      {
        path: 'turnos',
        title: 'Turnos',
        canActivate: [accessGuard],
        data: { access: { permission: 'organization.manage' } },
        loadComponent: () =>
          import('./content/turnos-areas/turnos/turnos.component').then((m) => m.TurnosComponent),
      },
      {
        path: 'areas',
        title: 'Áreas',
        canActivate: [accessGuard],
        data: { access: { permission: 'organization.manage' } },
        loadComponent: () =>
          import('./content/turnos-areas/areas/areas.component').then((m) => m.AreasComponent),
      },
      // Enlaces viejos de cuando estaban juntas
      { path: 'turnos-areas', redirectTo: 'turnos' },
      {
        path: 'festivos',
        title: 'Días festivos',
        canActivate: [accessGuard],
        data: { access: { permission: 'organization.manage' } },
        loadComponent: () =>
          import('./content/festivos/festivos.component').then((m) => m.FestivosComponent),
      },
      {
        path: 'usuarios',
        title: 'Usuarios y roles',
        canActivate: [accessGuard],
        data: { access: { permission: 'users.manage' } },
        loadComponent: () =>
          import('./content/usuarios/usuarios.component').then((m) => m.UsuariosComponent),
      },
      {
        path: 'kioskos',
        title: 'Kioskos',
        canActivate: [accessGuard],
        data: { access: { permission: 'kiosks.manage', module: 'kiosks' } },
        loadComponent: () =>
          import('./content/kioskos/kioskos.component').then((m) => m.KioskosComponent),
      },
      {
        path: 'suscripcion',
        title: 'Suscripción',
        canActivate: [accessGuard],
        data: { access: { roles: ['owner', 'admin'] } },
        loadComponent: () =>
          import('./content/suscripcion/suscripcion.component').then((m) => m.SuscripcionComponent),
      },
      {
        path: 'configuracion',
        title: 'Configuración',
        canActivate: [accessGuard],
        data: { access: { roles: ['owner'] } },
        loadComponent: () =>
          import('./content/configuracion/configuracion.component').then(
            (m) => m.ConfiguracionComponent,
          ),
      },
      { path: '**', redirectTo: '' },
    ],
  },
  {
    path: '**',
    title: 'Página no encontrada',
    loadComponent: () => import('./error/error.component').then((m) => m.ErrorComponent),
  },
];
