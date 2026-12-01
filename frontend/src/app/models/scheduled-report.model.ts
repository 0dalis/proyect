export type ReportFrequency = 'weekly' | 'biweekly' | 'monthly';
export type ReportScope = 'all' | 'areas' | 'employees';

/** Reporte de asistencia que se envía solo por correo (Plus y Premium). */
export interface ScheduledReport {
  id: number;
  name: string;
  frequency: ReportFrequency;
  /** Semanal: 1 = lunes … 7 = domingo. */
  weekday: number | null;
  /** Quincenal: dos días; mensual: uno. 0 = último día del mes. */
  month_days: number[] | null;
  /** "06:00", "18:30" (hora de la empresa). */
  send_time: string;
  employees_scope: ReportScope;
  area_ids: number[] | null;
  employee_ids: number[] | null;
  format: 'pdf' | 'xlsx';
  detail: 'summary' | 'detailed';
  recipients: string[];
  include_payroll: boolean;
  payroll_acknowledged: boolean;
  include_bonuses: boolean;
  is_active: boolean;
  /** Lo enviaron a mano: el próximo automático se omite. */
  skip_next_run: boolean;
  next_run_at: string | null;
  last_sent_at: string | null;
  last_status: 'sent' | 'failed' | 'skipped' | null;
  last_error: string | null;
  /** "Días 13 y 27 · 09:00" */
  schedule_label: string;
}

export interface ScheduledReportOptions {
  areas: { id: number; name: string }[];
  employees: { id: number; name: string; code: string }[];
  can_payroll: boolean;
  can_bonuses: boolean;
  timezone: string;
  /** Empleados sin oficina, turno o área: no salen en los reportes hasta organizarlos. */
  pending_setup: number;
}

export interface ScheduledReportList {
  data: ScheduledReport[];
  max: number;
  options: ScheduledReportOptions;
}

export type ScheduledReportPayload = Omit<
  ScheduledReport,
  'id' | 'is_active' | 'skip_next_run' | 'next_run_at' | 'last_sent_at' | 'last_status' | 'last_error' | 'schedule_label'
>;
