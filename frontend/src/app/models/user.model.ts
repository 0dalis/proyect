import type { BillingInterval } from './plan.model';

export type RoleName = 'owner' | 'admin' | 'manager' | 'employee';

export interface CurrentUser {
  id: number;
  name: string;
  email: string;
  role: RoleName;
  role_label: string;
  /** Contraseña temporal: antes de seguir debe cambiarla y crear su PIN. */
  must_change_password: boolean;
  /** Dueño y administradores pueden calificar AsistControl. */
  can_rate: boolean;
  permissions: string[];
  /** Foto de la cuenta (navbar y Mi perfil); null si aún no hay. */
  avatar_url: string | null;
  employee: {
    id: number;
    name: string;
    employee_code: string;
    area_id: number;
    office_id: number;
    shift_id: number;
    has_pin: boolean;
  } | null;
  company: {
    id: number;
    name: string;
    /** Letras de los códigos de empleado (JASY de JASY-0005). */
    employee_code_prefix: string;
    /** Logotipo en la marca del sidebar; null si no hay. */
    logo_url: string | null;
    /** Color de la app móvil de los empleados (#RRGGBB); null = el de AsistControl. */
    brand_color?: string | null;
    /** Código de empresa: los empleados lo usan para entrar a la app. */
    code: string;
    /** Zona horaria de la empresa; cada oficina puede tener la suya. */
    timezone: string;
    /** Desde cuándo existe en el sistema (yyyy-mm-dd): pre-nómina y reportes no van antes. */
    started_on: string;
    status: string;
    status_label: string;
    plan: string;
    plan_slug: string;
    billing_interval: BillingInterval | null;
    /** Primera vez del dueño: solo ve el modal de bienvenida (términos, plan, tarjeta). */
    onboarding: boolean;
    trial_ends_at: string | null;
    /** Cobro fallido: a los 3 días pasa a Free. */
    past_due_since: string | null;
    /** Próximo cobro (null en Free o con la renovación cancelada). */
    renews_at: string | null;
    /** Renovación cancelada: ese día pasa a Free. */
    plan_ends_at: string | null;
    /** Módulos que el panel muestra (plan + switches del dueño). */
    modules: string[];
    /** Módulos que trae el plan. */
    plan_modules: string[];
    employees_can_use_web: boolean;
    payroll_enabled: boolean;
    bonuses_enabled: boolean;
    /** Descontar el séptimo día proporcional por falta injustificada (art. 69 LFT). */
    deduct_seventh_day: boolean;
    /** Meta de asistencia diaria (%) del inicio; la fija el dueño. */
    attendance_goal: number;
    /** Días que se guarda la foto del lugar de trabajo al checar; 0 = su plan no la incluye. */
    punch_photo_days: number;
    limits: { employees: number; offices: number };
  };
  /** Oficina para el clima: la del empleado o la primera de la empresa con coordenadas. */
  weather_location?: { latitude: number; longitude: number; place: string } | null;
}

/** Datos editables de "Mi perfil" (GET me/profile). */
export interface MyProfile {
  name: string;
  email: string;
  /** Solo si la cuenta está ligada a un empleado: se editan en su ficha. */
  first_name: string | null;
  last_name: string | null;
  phone: string | null;
  position: string | null;
  linked_employee: boolean;
  last_login_at: string | null;
  member_since: string | null;
  /** Navegadores y tokens de la app abiertos, sin contar este. */
  other_sessions: number;
}

export interface MyProfileUpdate {
  name?: string;
  first_name?: string;
  last_name?: string;
  phone?: string | null;
  email: string;
  current_password?: string;
}
