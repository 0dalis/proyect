/** Tema de la pantalla del kiosko web (lo elige el panel). */
export type KioskTheme = 'light' | 'dark' | 'system';

export interface Kiosk {
  id: number;
  name: string;
  office_id: number;
  is_active: boolean;
  theme: KioskTheme;
  last_seen_at: string | null;
  office?: { id: number; name: string };
  token?: string;
}

export interface KioskInfo {
  kiosk: { id: number; name: string; theme: KioskTheme };
  office: { id: number; name: string; timezone: string; latitude: number | null; longitude: number | null };
  company: { id: number; name: string; employee_code_prefix: string };
}

export interface PunchResult {
  type: 'check_in' | 'check_out';
  status: string;
  minutes_late: number;
  recorded_at: string;
  /** Hora en la oficina del kiosko (HH:mm). */
  local_time: string;
  timezone: string;
  duplicate: boolean;
  /** photo: data URI de su foto (null si no tiene o pesa mucho: se muestran iniciales). */
  employee: { name: string; employee_code: string; photo?: string | null };
  /**
   * 202: la empresa está pasando a su base dedicada; la checada se registra
   * al terminar y solo vienen employee, deferred y message.
   */
  deferred?: boolean;
  message?: string;
}
