import { NgFor, NgIf } from '@angular/common';
import { Component, ElementRef, EventEmitter, Input, OnInit, Output, ViewChild } from '@angular/core';
import { EmployeeDay, EmployeeDetail } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { REQUEST_TYPE_LABELS } from '../../../utils/labels';
import { SkeletonComponent } from '../../shippets/skeleton/skeleton.component';
import { DAY_LABELS } from '../estadisticas/estadisticas.component';
import { DiaDetalleComponent } from './dia-detalle/dia-detalle.component';

/** Primer día del mes a las 00:00, para comparar y navegar el calendario. */
function startOfMonth(date: Date): Date {
  return new Date(date.getFullYear(), date.getMonth(), 1);
}

/**
 * Calendario mensual de asistencia, desde el mes de alta hasta el actual.
 * El padre llama a `capture()` para pegar la imagen en el reporte PDF.
 *   <app-detalle-calendario [key]="e.public_id" [employee]="e"></app-detalle-calendario>
 */
@Component({
  selector: 'app-detalle-calendario',
  standalone: true,
  imports: [NgIf, NgFor, SkeletonComponent, DiaDetalleComponent],
  templateUrl: './calendario.component.html',
  styleUrl: './calendario.component.css',
})
export class DetalleCalendarioComponent implements OnInit {
  @Input() key = '';
  @Input() employee!: EmployeeDetail;
  /** Permiso attendance.manage: corrige desde el modal del día. */
  @Input() canManage = false;
  @Input() isOwner = false;
  /** Tras corregir algo en el modal: el padre recarga estadísticas e historial. */
  @Output() changed = new EventEmitter<void>();

  /** Día abierto en el modal. */
  selected: EmployeeDay | null = null;

  @ViewChild('calendarCard') calendarCard?: ElementRef<HTMLElement>;

  weekdays = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
  legend = [
    { tone: 'on-time', label: 'A tiempo' },
    { tone: 'late', label: 'Retardo' },
    { tone: 'absent', label: 'Falta' },
    { tone: 'excused', label: 'Permiso' },
    { tone: 'justified', label: 'Justificada' },
    { tone: 'manual', label: 'Manual (RH)' },
    { tone: 'holiday', label: 'Festivo' },
    { tone: 'rest', label: 'No laborable' },
    { tone: 'pending', label: 'Por venir' },
  ];
  /** Hoy en la zona del navegador, para el anillo del día actual. */
  today = new Date().toLocaleDateString('en-CA');

  anchor = startOfMonth(new Date());
  loading = true;
  /** Huecos al inicio y al final para cuadrar semanas (lunes primero). */
  cells: (EmployeeDay | null)[] = [];

  constructor(
    private empleadoService: EmpleadoService,
    private toast: ToastService,
  ) {}

  /** Mes de su inicio de registro: antes no hay datos, el calendario no retrocede más allá. */
  get minMonth(): Date {
    const raw = this.employee?.tracking_starts_on ?? this.employee?.created_at ?? null;
    return startOfMonth(raw ? new Date(raw) : new Date());
  }

  get label(): string {
    // "diciembre de 2026" → "Diciembre de 2026"
    const text = this.anchor.toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });
    return text.charAt(0).toUpperCase() + text.slice(1);
  }

  get canGoPrev(): boolean {
    return this.anchor > this.minMonth;
  }

  get canGoNext(): boolean {
    return this.anchor < startOfMonth(new Date());
  }

  ngOnInit(): void {
    this.loadCalendar();
  }

  loadCalendar(): void {
    this.loading = true;
    this.empleadoService.stats(this.key, 'month', this.anchor.toLocaleDateString('en-CA')).subscribe({
      next: (stats) => {
        const lead = (this.anchor.getDay() + 6) % 7;
        const cells: (EmployeeDay | null)[] = Array(lead).fill(null);
        cells.push(...stats.days);
        while (cells.length % 7 !== 0) {
          cells.push(null);
        }
        this.cells = cells;
        // El modal abierto muestra el día ya actualizado
        if (this.selected) {
          this.selected = stats.days.find((d) => d.date === this.selected!.date) ?? null;
        }
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  move(step: number): void {
    const next = new Date(this.anchor);
    next.setMonth(next.getMonth() + step, 1);
    if (next < this.minMonth || next > startOfMonth(new Date())) {
      return;
    }
    this.anchor = next;
    this.loadCalendar();
  }

  /** Días fuera de la relación laboral no tienen nada que mostrar. */
  isOpenable(day: EmployeeDay): boolean {
    return day.status !== 'not_employed';
  }

  onDayChanged(): void {
    this.loadCalendar();
    this.changed.emit();
  }

  dayNumber(day: EmployeeDay): number {
    return Number(day.date.slice(8, 10));
  }

  /** Alguna checada del día la capturó RH a mano (no la hizo el empleado). */
  isManual(day: EmployeeDay): boolean {
    return day.records?.some((r) => r.channel === 'manual') ?? false;
  }

  tone(day: EmployeeDay): string {
    // Con checada manual no se pinta como un día normal "a tiempo"/"retardo"
    if ((day.status === 'on_time' || day.status === 'late') && this.isManual(day)) {
      return 'manual';
    }
    // Hoy sin entrada y ya pasó su hora: amarillo como retardo
    if (day.status === 'pending' && day.overdue) {
      return 'late';
    }
    // Una falta cubierta con justificación va en morado, no en verde como vacaciones/permiso
    if (day.status === 'excused' && day.excused_type === 'justification') {
      return 'justified';
    }
    switch (day.status) {
      case 'on_time':
        return 'on-time';
      case 'absent':
        return day.justified ? 'justified' : 'absent';
      case 'late':
      case 'excused':
      case 'holiday':
      case 'rest':
      case 'pending':
        return day.status;
      default:
        return 'off';
    }
  }

  icon(day: EmployeeDay): string | null {
    if (this.tone(day) === 'manual') {
      return 'bi-pencil';
    }
    if (day.status === 'pending' && day.overdue) {
      return 'bi-hourglass-split';
    }
    if (day.status === 'absent') {
      return day.justified ? 'bi-bell' : 'bi-x-lg';
    }
    if (day.status === 'excused') {
      const icons: Record<string, string> = {
        vacation: 'bi-airplane',
        justification: 'bi-info-circle',
        leave: 'bi-exclamation-circle',
        leave_unpaid: 'bi-dash-circle',
      };
      return icons[day.excused_type ?? ''] ?? 'bi-exclamation-circle';
    }
    const icons: Record<string, string> = { holiday: 'bi-star', late: 'bi-clock', on_time: 'bi-check2' };
    return icons[day.status] ?? null;
  }

  title(day: EmployeeDay): string {
    const parts: string[] = [];
    if (day.status === 'excused' && day.excused_type) {
      parts.push(REQUEST_TYPE_LABELS[day.excused_type] ?? 'Permiso');
    } else if (day.status === 'absent' && day.justified) {
      parts.push('Falta justificada');
    } else if (day.status === 'pending' && day.overdue) {
      parts.push('Sin entrada: ya pasó su hora');
    } else if (day.status === 'holiday' && day.holiday) {
      parts.push(`Festivo: ${day.holiday}`);
    } else {
      parts.push(DAY_LABELS[day.status] ?? day.status);
    }
    if (day.check_in) parts.push(`Entrada ${day.check_in}`);
    if (day.check_out) parts.push(`Salida ${day.check_out}`);
    if (day.missing_check_out) parts.push('Sin salida registrada');
    if (day.minutes_late) parts.push(`${day.minutes_late} min tarde`);
    if (this.isManual(day)) parts.push('Registro manual de RH');
    return parts.join(' · ');
  }

  /**
   * Foto del calendario tal como se ve en pantalla, para imprimirla al final
   * del PDF. Si no se puede (todavía cargando, sin datos, navegador sin
   * canvas) el reporte se descarga igual, sin la imagen.
   */
  async capture(): Promise<string | null> {
    const node = this.calendarCard?.nativeElement;
    if (!node || this.loading || this.cells.length === 0) {
      return null;
    }
    try {
      // Se carga solo al descargar el reporte, no en el bundle inicial
      const { default: html2canvas } = await import('html2canvas');
      // Sin botones de mes ni animaciones a medio camino durante la foto
      node.classList.add('is-capturing');
      void node.offsetWidth;
      try {
        const background = getComputedStyle(node.closest('.card') ?? node).backgroundColor || '#ffffff';
        const canvas = await html2canvas(node, { backgroundColor: background, scale: 2 });
        return canvas.toDataURL('image/png');
      } finally {
        node.classList.remove('is-capturing');
      }
    } catch {
      return null;
    }
  }
}
