import { firstValueFrom, Observable } from 'rxjs';
import { Paginated } from '../models';
import { Period } from './period';

const fmt = (ymd: string) =>
  new Date(`${ymd}T00:00`).toLocaleDateString('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });

/** "23 nov 2026 – 6 dic 2026", "Desde 23 nov 2026"… para el encabezado de lo impreso. */
export function periodText(period: Period): string {
  if (period.from && period.to) return `${fmt(period.from)} – ${fmt(period.to)}`;
  if (period.from) return `Desde ${fmt(period.from)}`;
  return period.to ? `Hasta ${fmt(period.to)}` : 'Todas las fechas';
}

/**
 * Abre la ventana de imprimir del navegador ("Guardar como PDF"): el PDF lo arma
 * el navegador, no el servidor. El título de la pestaña es el nombre del archivo.
 */
export function printAs(fileName: string): void {
  const title = document.title;
  document.title = fileName;
  window.print(); // bloquea hasta cerrar el diálogo
  document.title = title;
}

/** Máximo de filas para imprimir: más que eso conviene acotar el filtro (y el navegador se alenta). */
export const PRINT_MAX_ROWS = 3000;

/**
 * Trae todas las páginas del filtro (de 500 en 500) para imprimir la lista completa,
 * no solo la página en pantalla. Si son más de PRINT_MAX_ROWS no trae nada y avisa.
 */
export async function fetchAllPages<T>(
  fetchPage: (page: number, perPage: number) => Observable<Paginated<T>>,
  max = PRINT_MAX_ROWS,
): Promise<T[]> {
  const first = await firstValueFrom(fetchPage(1, 500));
  if (first.total > max) {
    throw new Error(`Son ${first.total.toLocaleString('es-MX')} registros. Acota los filtros (máximo ${max.toLocaleString('es-MX')} por PDF).`);
  }
  const rows = [...first.data];
  for (let page = 2; page <= first.last_page; page++) {
    rows.push(...(await firstValueFrom(fetchPage(page, 500))).data);
  }
  return rows;
}
