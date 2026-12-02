export const WEEKDAYS = [
  { value: 1, short: 'L', label: 'Lunes' },
  { value: 2, short: 'M', label: 'Martes' },
  { value: 3, short: 'X', label: 'Miércoles' },
  { value: 4, short: 'J', label: 'Jueves' },
  { value: 5, short: 'V', label: 'Viernes' },
  { value: 6, short: 'S', label: 'Sábado' },
  { value: 7, short: 'D', label: 'Domingo' },
];

export const STATUS_LABELS: Record<string, string> = {
  on_time: 'A tiempo',
  late: 'Retardo',
  absent: 'Falta',
  early_leave: 'Salida anticipada',
  pending: 'Pendiente',
  approved: 'Aprobada',
  rejected: 'Rechazada',
  active: 'Activo',
  inactive: 'Inactivo',
  terminated: 'Baja',
};

export const REQUEST_TYPE_LABELS: Record<string, string> = {
  justification: 'Justificación',
  late_arrival: 'Llegada tarde',
  early_departure: 'Salida anticipada',
  vacation: 'Vacaciones',
  leave: 'Permiso con goce',
  leave_unpaid: 'Permiso sin goce',
  home_office: 'Home office',
};

export const CHANNEL_LABELS: Record<string, string> = {
  app_biometric: 'App · biometría',
  app_pin: 'App · PIN',
  kiosk_qr: 'Kiosko · QR',
  kiosk_pin: 'Kiosko · PIN',
  app_kiosk_qr: 'Kiosko en app · QR',
  app_kiosk_pin: 'Kiosko en app · PIN',
  manual: 'Manual',
};

/** Estado de la app de un empleado (la regla vive en el backend: User::appStatusOf). Igual en Empleados, su ficha y Usuarios. */
export type AppStatus = 'kiosk' | 'pending' | 'active' | 'blocked';
export const APP_STATUS: Record<AppStatus, { label: string; icon: string; css: string; hint: string }> = {
  kiosk: {
    label: 'Solo kiosko',
    icon: 'display',
    css: 'text-neutral-500',
    hint: 'No tiene la app: checa en el kiosko con su PIN o credencial.',
  },
  pending: {
    label: 'App · aún no entra',
    icon: 'hourglass-split',
    css: 'text-amber-600 dark:text-amber-400',
    hint: 'Ya tiene la app activada, pero no ha iniciado sesión o no ha cambiado su contraseña temporal. Mientras, checa en el kiosko.',
  },
  active: { label: 'Con app', icon: 'phone', css: 'text-green-700 dark:text-green-400', hint: 'Ya entró a la app y puede checar desde su celular.' },
  blocked: { label: 'App bloqueada', icon: 'slash-circle', css: 'text-red-600 dark:text-red-400', hint: 'Su acceso está bloqueado; su historial se conserva.' },
};
