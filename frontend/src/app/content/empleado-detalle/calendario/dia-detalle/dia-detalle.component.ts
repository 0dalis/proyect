import { NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, Output } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { EmployeeDay, EmployeeDayRecord } from '../../../../models';
import { AsistenciaService } from '../../../../services/asistencia.service';
import { DialogService } from '../../../../services/dialog.service';
import { ToastService } from '../../../../services/toast.service';
import { errorMessage } from '../../../../utils/error-message';
import { REQUEST_TYPE_LABELS } from '../../../../utils/labels';
import { ModalComponent } from '../../../shippets/modal/modal.component';
import { DAY_LABELS } from '../../estadisticas/estadisticas.component';

const RECORD_STATUS: Record<EmployeeDayRecord['status'], string> = {
  on_time: 'A tiempo',
  late: 'Retardo',
  absent: 'Falta',
  early_leave: 'Salida anticipada',
};

const CHANNELS: Record<string, string> = {
  app_biometric: 'App · huella',
  app_pin: 'App · PIN',
  app_kiosk_qr: 'Kiosko en app · QR',
  app_kiosk_pin: 'Kiosko en app · PIN',
  kiosk_qr: 'Kiosko · QR',
  kiosk_pin: 'Kiosko · PIN',
  manual: 'Registro manual',
};

type Row = { type: EmployeeDayRecord['type']; label: string; record: EmployeeDayRecord | null };

/**
 * Detalle de un día del calendario. Con permiso de asistencia, RH corrige la
 * hora (el backend recalcula retardo y tiempo extra), registra la checada que
 * falte, la elimina o justifica la falta. Cada cambio pide motivo
 * (obligatorio salvo para el dueño) y queda en el Historial.
 *   <app-dia-detalle [day]="d" [employeeId]="e.id" [canManage]="true" [isOwner]="false" (changed)="..." (closed)="...">
 */
@Component({
  selector: 'app-dia-detalle',
  standalone: true,
  imports: [NgIf, NgFor, FormsModule, ModalComponent],
  templateUrl: './dia-detalle.component.html',
})
export class DiaDetalleComponent implements OnChanges {
  @Input({ required: true }) day!: EmployeeDay;
  @Input({ required: true }) employeeId!: number;
  @Input() canManage = false;
  @Input() isOwner = false;
  @Output() changed = new EventEmitter<void>();
  @Output() closed = new EventEmitter<void>();

  /** Entrada y salida; se arman solo cuando cambia el día (objetos estables para *ngFor). */
  rows: Row[] = [];

  /** Fila con la hora en edición (corregir o registrar). */
  editing: Row['type'] | null = null;
  time = '';

  constructor(
    private asistencia: AsistenciaService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  get heading(): string {
    const date = new Date(`${this.day.date}T12:00:00`);
    const text = date.toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    return text.charAt(0).toUpperCase() + text.slice(1);
  }

  get statusLabel(): string {
    const day = this.day;
    if (day.status === 'excused' && day.excused_type) return REQUEST_TYPE_LABELS[day.excused_type] ?? 'Permiso';
    if (day.status === 'holiday' && day.holiday) return `Festivo: ${day.holiday}`;
    if (day.status === 'absent' && day.justified) return 'Falta justificada';
    return DAY_LABELS[day.status] ?? day.status;
  }

  ngOnChanges(): void {
    const find = (type: Row['type']) => this.day.records.find((r) => r.type === type) ?? null;
    this.rows = [
      { type: 'check_in', label: 'Entrada', record: find('check_in') },
      { type: 'check_out', label: 'Salida', record: find('check_out') },
    ];
  }

  get checkIn(): EmployeeDayRecord | null {
    return this.rows[0].record;
  }

  /** Días por venir: solo lectura. */
  get isFuture(): boolean {
    return this.day.date > new Date().toLocaleDateString('en-CA');
  }

  /** La salida manual solo se puede registrar si ya hay entrada (si no, el backend la toma como entrada). */
  canAdd(row: Row): boolean {
    return this.canManage && !this.isFuture && !row.record && (row.type === 'check_in' || !!this.checkIn);
  }

  /** Falta o retardo en la entrada: se justifica la checada. */
  get justifiableRecord(): EmployeeDayRecord | null {
    const record = this.checkIn;
    return record && (record.status === 'late' || record.status === 'absent') ? record : null;
  }

  /** Falta sin checada (o ya justificada con permiso de un día). */
  get canJustifyDay(): boolean {
    return !this.checkIn && (this.day.status === 'absent' || this.day.justification_id !== null);
  }

  statusOf(record: EmployeeDayRecord): string {
    return RECORD_STATUS[record.status] ?? record.status;
  }

  channelOf(record: EmployeeDayRecord): string {
    return CHANNELS[record.channel] ?? record.channel;
  }

  hours(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return [h ? `${h} h` : '', m ? `${m} min` : ''].filter(Boolean).join(' ');
  }

  startEdit(row: Row): void {
    this.editing = row.type;
    this.time = row.record?.time ?? (row.type === 'check_in' ? '09:00' : '18:00');
  }

  async saveTime(row: Row): Promise<void> {
    if (!/^\d{2}:\d{2}$/.test(this.time)) return;
    const reason = await this.askReason(row.record ? `Corregir ${row.label.toLowerCase()}` : `Registrar ${row.label.toLowerCase()}`);
    if (reason === null) return;
    this.run(
      row.record
        ? this.asistencia.updateTime(row.record.id, this.time, reason)
        : this.asistencia.registerManual(this.employeeId, `${this.day.date} ${this.time}`, reason),
      row.record ? 'Hora corregida.' : `${row.label} registrada.`,
    );
  }

  async remove(row: Row): Promise<void> {
    if (!row.record) return;
    const reason = await this.askReason(`Eliminar ${row.label.toLowerCase()} de las ${row.record.time}`, 'danger');
    if (reason === null) return;
    this.run(this.asistencia.remove(row.record.id, reason), `${row.label} eliminada.`);
  }

  async toggleJustified(): Promise<void> {
    const record = this.justifiableRecord;
    if (record) {
      const reason = await this.askReason(record.is_justified ? 'Quitar justificación' : 'Justificar');
      if (reason === null) return;
      this.run(this.asistencia.setJustified(record.id, !record.is_justified, reason), 'Justificación actualizada.');
      return;
    }
    const id = this.day.justification_id;
    const reason = await this.askReason(id ? 'Quitar justificación' : 'Justificar falta');
    if (reason === null) return;
    this.run(
      id ? this.asistencia.unjustifyDay(id, reason) : this.asistencia.justifyDay(this.employeeId, this.day.date, reason),
      'Justificación actualizada.',
    );
  }

  /** null = canceló. El dueño puede dejarlo vacío; RH no. */
  private askReason(title: string, variant: 'primary' | 'danger' = 'primary'): Promise<string | null> {
    return this.dialog.prompt({
      title,
      inputLabel: this.isOwner ? 'Motivo (opcional)' : 'Motivo',
      placeholder: 'Ej. olvidó checar, autorizó tiempo extra',
      required: !this.isOwner,
      variant,
      confirmText: 'Guardar',
    });
  }

  private run(request: Observable<unknown>, message: string): void {
    const done = this.dialog.processing();
    request.subscribe({
      next: () => {
        done();
        this.editing = null;
        this.toast.success(message);
        this.changed.emit();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}
