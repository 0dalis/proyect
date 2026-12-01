import { RouteAccess } from '../../../guard/access.guard';

export interface NavItem {
  path: string;
  label: string;
  /** Nombre de Bootstrap Icons sin el prefijo bi- (house-door, people…) */
  icon: string;
  access?: RouteAccess;
}

export interface NavGroup {
  label: string;
  /** Icono de la sección: solo se ve con el menú contraído */
  icon: string;
  items: NavItem[];
}

/**
 * Menú lateral (un solo arreglo). Las reglas de `access` son las mismas de
 * `data.access` en app.routes.ts; el sidebar las filtra con canAccess(), así
 * nunca se muestra un enlace que el guard rechace.
 */
export const PANEL_NAVIGATION: NavGroup[] = [
  {
    label: 'Mi espacio',
    icon: 'person-badge',
    items: [
      { path: '/panel', label: 'Inicio', icon: 'house-door' },
      { path: '/panel/perfil', label: 'Mi perfil', icon: 'person-circle' },
      { path: '/panel/notificaciones', label: 'Notificaciones', icon: 'bell' },
      { path: '/panel/solicitudes', label: 'Solicitudes', icon: 'file-earmark-text' },
    ],
  },
  {
    label: 'Equipo',
    icon: 'people-fill',
    items: [
      { path: '/panel/empleados', label: 'Empleados', icon: 'people', access: { permission: 'employees.view' } },
      { path: '/panel/asistencia', label: 'Asistencia', icon: 'clock-history' },
      { path: '/panel/reportes', label: 'Reportes', icon: 'bar-chart-line', access: { permission: 'reports.view', module: 'reports' } },
      {
        path: '/panel/reportes/programados',
        label: 'Reportes programados',
        icon: 'envelope-paper',
        access: { permission: 'reports.view', module: 'scheduled_reports', roles: ['owner', 'admin'] },
      },
      { path: '/panel/avisos', label: 'Enviar avisos', icon: 'megaphone', access: { permission: 'announcements.send', module: 'announcements' } },
      { path: '/panel/eventos', label: 'Eventos', icon: 'calendar-event', access: { permission: 'announcements.send', module: 'events' } },
    ],
  },
  {
    label: 'Nómina',
    icon: 'cash-stack',
    items: [
      {
        path: '/panel/prenomina',
        label: 'Pre-nómina',
        icon: 'cash-stack',
        access: { permission: 'payroll.manage', module: 'payroll' },
      },
      { path: '/panel/bonos', label: 'Bonos y prestaciones', icon: 'award', access: { permission: 'bonuses.manage', module: 'bonuses' } },
    ],
  },
  {
    label: 'Empresa',
    icon: 'building',
    items: [
      { path: '/panel/oficinas', label: 'Oficinas y geocerca', icon: 'geo-alt', access: { permission: 'organization.manage' } },
      { path: '/panel/turnos', label: 'Turnos', icon: 'clock', access: { permission: 'organization.manage' } },
      { path: '/panel/areas', label: 'Áreas', icon: 'diagram-3', access: { permission: 'organization.manage' } },
      { path: '/panel/festivos', label: 'Días festivos', icon: 'calendar-heart', access: { permission: 'organization.manage' } },
      { path: '/panel/usuarios', label: 'Usuarios y roles', icon: 'shield-lock', access: { permission: 'users.manage' } },
      { path: '/panel/kioskos', label: 'Kioskos', icon: 'display', access: { permission: 'kiosks.manage', module: 'kiosks' } },
      { path: '/panel/bitacora', label: 'Bitácora', icon: 'journal-text', access: { permission: 'audit.view', module: 'audit' } },
      { path: '/panel/suscripcion', label: 'Suscripción', icon: 'credit-card', access: { roles: ['owner', 'admin'] } },
      { path: '/panel/configuracion', label: 'Configuración', icon: 'gear', access: { roles: ['owner'] } },
    ],
  },
];
