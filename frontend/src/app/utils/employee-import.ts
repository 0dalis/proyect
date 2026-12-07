export type SalaryPeriod = 'monthly' | 'biweekly' | 'weekly' | 'daily';
export type EmploymentKind = 'permanent' | 'temporary';

/** Fila lista para enviar a Laravel (POST /employees/import). Solo nombre y apellidos son obligatorios. */
export interface ImportRow {
  first_name: string;
  last_name: string;
  salary: number | null;
  salary_period: SalaryPeriod | null;
  /** Antigüedad real (YYYY-MM-DD), para quien ya trabajaba antes del sistema. */
  hired_on: string | null;
  position: string | null;
  email: string | null;
  office_id: number | null;
  shift_id: number | null;
  area_id: number | null;
  employment_type: EmploymentKind | null;
  contract_ends_on: string | null;
}

export interface ParsedLine {
  line: number;
  row: ImportRow;
  /** Texto original del sueldo, para mostrarlo en la vista previa. */
  salaryText: string;
  /** Nombres tal como venían (para la vista previa). */
  officeName: string;
  areaName: string;
  shiftName: string;
  /** Trae oficina, turno, área y tipo: entra activo sin pasar por Organizar. */
  complete: boolean;
  errors: string[];
}

/** Catálogos de la empresa para traducir los nombres del archivo a ids. */
export interface ImportCatalogs {
  offices: { id: number; name: string }[];
  areas: { id: number; name: string }[];
  shifts: { id: number; name: string; office_id: number }[];
}

type Column = keyof Omit<ImportRow, 'salary_period'> | 'office' | 'area' | 'shift' | 'type';

/** Orden cuando no hay encabezado (pegado desde Excel). Sueldo sigue en 3.º lugar: las plantillas viejas funcionan. */
export const IMPORT_COLUMNS: { key: Column; label: string }[] = [
  { key: 'first_name', label: 'Nombre' },
  { key: 'last_name', label: 'Apellidos' },
  { key: 'salary', label: 'Sueldo' },
  { key: 'hired_on', label: 'Ingreso' },
  { key: 'position', label: 'Puesto' },
  { key: 'email', label: 'Correo' },
  { key: 'office', label: 'Oficina' },
  { key: 'area', label: 'Área' },
  { key: 'shift', label: 'Turno' },
  { key: 'type', label: 'Tipo' },
  { key: 'contract_ends_on', label: 'Fin de contrato' },
];

/** Encabezados que se reconocen (sin acentos ni mayúsculas). */
const HEADER_ALIASES: Record<string, Column> = {
  nombre: 'first_name',
  nombres: 'first_name',
  'nombre(s)': 'first_name',
  apellidos: 'last_name',
  apellido: 'last_name',
  sueldo: 'salary',
  salario: 'salary',
  ingreso: 'hired_on',
  'fecha de ingreso': 'hired_on',
  antiguedad: 'hired_on',
  puesto: 'position',
  correo: 'email',
  email: 'email',
  'correo electronico': 'email',
  oficina: 'office',
  area: 'area',
  turno: 'shift',
  tipo: 'type',
  'tipo de contrato': 'type',
  contrato: 'type',
  'fin de contrato': 'contract_ends_on',
};

/** Límites del archivo: lo que pase de aquí no es una lista de empleados. */
export const IMPORT_MAX_BYTES = 1024 * 1024;
export const IMPORT_MAX_ROWS = 500;

/** Letras (con acentos), espacios, punto, apóstrofo y guion; igual que el backend. */
const NAME_PATTERN = /^[\p{L}\p{M}][\p{L}\p{M} .'-]*$/u;
/** Excel ejecuta como fórmula lo que empieza así (inyección en CSV). */
const FORMULA_START = /^[=+\-@]/;
// eslint-disable-next-line no-control-regex
const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;

/**
 * ¿Parece texto de un CSV? Rechaza binarios (un .xlsx renombrado, un ejecutable,
 * una imagen): bytes nulos o muchos caracteres de control.
 */
export function looksLikeText(content: string): boolean {
  if (content.includes('\u0000')) {
    return false;
  }
  const sample = content.slice(0, 4096);
  const control = sample.match(/[\u0001-\u0008\u000B\u000C\u000E-\u001F�]/g)?.length ?? 0;
  return control <= sample.length * 0.01;
}

/**
 * Lee lo que el usuario pegó desde Excel (columnas separadas por tabulador) o
 * un CSV (coma o punto y coma). Con encabezado, las columnas se toman por su
 * nombre y en cualquier orden; sin él, en el orden de IMPORT_COLUMNS. Solo
 * nombre y apellidos son obligatorios.
 *
 *   Nombre  Apellidos   Sueldo   Ingreso     Puesto   Correo  Oficina  Área  Turno     Tipo
 *   Ana     López       Q:4750   15/03/2019  Cajera   …       Centro   Caja  Matutino  Planta
 */
export function parseEmployeeImport(text: string, catalogs: ImportCatalogs, today = isoToday()): ParsedLine[] {
  const lines = text
    .replace(/^﻿/, '')
    .split(/\r?\n/)
    .map((line, index) => ({ text: line, number: index + 1 }))
    .filter((line) => line.text.trim() !== '');

  let columns: (Column | null)[] = IMPORT_COLUMNS.map((c) => c.key);
  // Encabezado: al menos dos celdas con nombre de columna conocido (en cualquier orden)
  const header = lines.length ? splitCells(lines[0].text).map((cell) => HEADER_ALIASES[normalize(cell)] ?? null) : [];
  if (header.filter(Boolean).length >= 2) {
    columns = header;
    lines.shift();
  }

  const seenEmails = new Set<string>();

  return lines.map(({ text: raw, number }) => {
    const cells = splitCells(raw).map((cell) => cell.trim());
    const value = (key: Column): string => {
      const index = columns.indexOf(key);
      return index === -1 ? '' : (cells[index] ?? '');
    };
    const errors: string[] = [];

    // Ninguna celda puede ser una fórmula de Excel ni traer caracteres de control
    if (cells.some((cell) => FORMULA_START.test(cell))) {
      errors.push('Una celda empieza con =, +, - o @ (no se aceptan fórmulas)');
    }
    if (cells.some((cell) => CONTROL_CHARS.test(cell))) {
      errors.push('La fila tiene caracteres no permitidos');
    }

    const firstName = value('first_name');
    const lastName = value('last_name');
    if (!firstName) errors.push('Falta el nombre');
    if (!lastName) errors.push('Faltan los apellidos');
    if (firstName.length > 80 || lastName.length > 80) errors.push('Nombre o apellidos muy largos');
    if ((firstName && !NAME_PATTERN.test(firstName)) || (lastName && !NAME_PATTERN.test(lastName))) {
      errors.push('Nombre y apellidos solo pueden tener letras, espacios, punto, apóstrofo o guion');
    }

    const salaryText = value('salary');
    const salary = parseSalary(salaryText);
    if (salary.error) errors.push(salary.error);

    const hiredOn = parseDate(value('hired_on'), 'Ingreso', errors);
    if (hiredOn && hiredOn > today) errors.push('La fecha de ingreso no puede ser futura');
    if (hiredOn && hiredOn < '1950-01-01') errors.push('La fecha de ingreso no es válida');

    const position = value('position');
    if (position.length > 120) errors.push('El puesto es muy largo');

    const email = value('email').toLowerCase();
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push(`Correo "${email}" no es válido`);
    if (email && seenEmails.has(email)) errors.push(`El correo ${email} está repetido`);
    if (email) seenEmails.add(email);

    const officeName = value('office');
    const areaName = value('area');
    const shiftName = value('shift');
    const office = findByName(catalogs.offices, officeName);
    const area = findByName(catalogs.areas, areaName);
    const shift = office
      ? findByName(
          catalogs.shifts.filter((s) => s.office_id === office.id),
          shiftName,
        )
      : undefined;
    if (officeName && !office) errors.push(`No existe la oficina "${officeName}"`);
    if (areaName && !area) errors.push(`No existe el área "${areaName}"`);
    if (shiftName && !officeName) errors.push('Para el turno indica también la oficina');
    if (shiftName && office && !shift) errors.push(`La oficina ${office.name} no tiene el turno "${shiftName}"`);

    const typeText = normalize(value('type'));
    const employmentType: EmploymentKind | null = !typeText
      ? null
      : ['planta', 'base', 'permanente', 'indefinido'].includes(typeText)
        ? 'permanent'
        : ['temporal', 'eventual', 'por obra'].includes(typeText)
          ? 'temporary'
          : null;
    if (typeText && !employmentType) errors.push(`Tipo "${value('type')}": usa Planta o Temporal`);

    const contractEndsOn = parseDate(value('contract_ends_on'), 'Fin de contrato', errors);
    if (employmentType === 'temporary' && !contractEndsOn) errors.push('Los temporales necesitan fecha de fin de contrato');

    const row: ImportRow = {
      first_name: firstName,
      last_name: lastName,
      salary: salary.amount,
      salary_period: salary.period,
      hired_on: hiredOn,
      position: position || null,
      email: email || null,
      office_id: office?.id ?? null,
      shift_id: shift?.id ?? null,
      area_id: area?.id ?? null,
      employment_type: employmentType,
      contract_ends_on: employmentType === 'temporary' ? contractEndsOn : null,
    };

    return {
      line: number,
      row,
      salaryText,
      officeName,
      areaName,
      shiftName,
      complete: !!(row.office_id && row.shift_id && row.area_id && row.employment_type),
      errors,
    };
  });
}

const SALARY_PERIODS: Record<string, SalaryPeriod> = { M: 'monthly', Q: 'biweekly', S: 'weekly', D: 'daily' };

/**
 * "M:9500" mensual · "Q:4750" quincenal · "S:2200" semanal · "D:450" diario · "" sin sueldo.
 * Acepta minúsculas, espacios y separador de miles ("q: 4,750.50").
 */
export function parseSalary(text: string): {
  amount: number | null;
  period: SalaryPeriod | null;
  error?: string;
} {
  const value = text.trim();
  if (!value) {
    return { amount: null, period: null };
  }

  const match = /^([mqsdMQSD])\s*:\s*\$?\s*([\d.,]+)$/.exec(value);
  if (!match) {
    return {
      amount: null,
      period: null,
      error: `Sueldo "${value}": usa M:9500 (mensual), Q:4750 (quincenal), S:2200 (semanal) o D:450 (diario)`,
    };
  }

  const amount = Number(match[2].replace(/,/g, ''));
  if (!Number.isFinite(amount) || amount <= 0 || amount > 9_999_999) {
    return { amount: null, period: null, error: `Sueldo "${value}" no es un monto válido` };
  }

  return { amount, period: SALARY_PERIODS[match[1].toUpperCase()] };
}

/** "15/03/2019", "15-03-2019" o "2019-03-15" → "2019-03-15"; null si viene vacía. */
export function parseDate(text: string, label: string, errors: string[]): string | null {
  const value = text.trim();
  if (!value) {
    return null;
  }
  const dmy = /^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/.exec(value);
  const ymd = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(value);
  const [y, m, d] = dmy ? [dmy[3], dmy[2], dmy[1]] : ymd ? [ymd[1], ymd[2], ymd[3]] : [];
  const date = y ? new Date(Date.UTC(Number(y), Number(m) - 1, Number(d))) : null;
  // 31/02 no existe: Date lo "corrige" a marzo, así se detecta
  if (!date || date.getUTCMonth() !== Number(m) - 1 || date.getUTCDate() !== Number(d)) {
    errors.push(`${label} "${value}": usa dd/mm/aaaa`);
    return null;
  }
  return date.toISOString().slice(0, 10);
}

/** Plantilla para descargar (se abre en Excel); con los nombres reales de la empresa si se pasan. */
export function importTemplate(catalogs?: ImportCatalogs): string {
  const office = catalogs?.offices[0]?.name ?? 'Matriz';
  const area = catalogs?.areas[0]?.name ?? 'General';
  const shift =
    catalogs?.shifts.find((s) => s.office_id === catalogs.offices[0]?.id)?.name ?? 'Turno matutino';
  const rows = [
    IMPORT_COLUMNS.map((c) => c.label),
    ['Ana', 'López Pérez', 'Q:4750', '15/03/2019', 'Cajera', 'ana@correo.com', office, area, shift, 'Planta', ''],
    ['Beto', 'Ruiz', 'D:450', '', '', '', office, area, shift, 'Temporal', '31/12/2026'],
    ['Caro', 'Díaz', '', '', '', '', '', '', '', '', ''],
  ];
  return '﻿' + rows.map((row) => row.map(csvCell).join(',')).join('\r\n') + '\r\n';
}

function csvCell(value: string): string {
  return /[",\r\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value;
}

function findByName<T extends { name: string }>(items: T[], name: string): T | undefined {
  const key = normalize(name);
  return key ? items.find((item) => normalize(item.name) === key) : undefined;
}

/** Sin acentos, minúsculas y espacios simples: "Área  Norte " → "area norte". */
function normalize(text: string): string {
  return text
    .replace(/^"|"$/g, '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();
}

function isoToday(): string {
  return new Date().toLocaleDateString('en-CA');
}

/** Tabulador (Excel), punto y coma o coma; respeta comillas de CSV. */
function splitCells(line: string): string[] {
  const separator = line.includes('\t') ? '\t' : line.includes(';') ? ';' : ',';
  const cells: string[] = [];
  let current = '';
  let quoted = false;

  for (let i = 0; i < line.length; i++) {
    const char = line[i];
    if (char === '"') {
      if (quoted && line[i + 1] === '"') {
        current += '"';
        i++;
      } else {
        quoted = !quoted;
      }
    } else if (char === separator && !quoted) {
      cells.push(current);
      current = '';
    } else {
      current += char;
    }
  }
  cells.push(current);

  return cells;
}
