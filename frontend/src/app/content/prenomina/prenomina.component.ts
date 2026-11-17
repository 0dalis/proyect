import { CurrencyPipe, NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { RouterLink } from '@angular/router';
import { PayrollPeriod, PayrollRow, PayrollTotals } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { NominaService, PayrollResponse } from '../../services/nomina.service';
import { ToastService } from '../../services/toast.service';
import { saveBlob } from '../../utils/download';
import { errorMessage } from '../../utils/error-message';
import { Period, periodPresets } from '../../utils/period';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PeriodPickerComponent } from '../shippets/period-picker/period-picker.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

/**
 * Pre-nómina: se calcula al momento para el periodo elegido. Al cerrarlo, el
 * cálculo queda guardado y esas fechas ya no se modifican (checadas,
 * justificaciones, solicitudes) hasta que el dueño lo reabra.
 */
@Component({
  selector: 'app-prenomina',
  standalone: true,
  imports: [NgIf, NgFor, CurrencyPipe, RouterLink, PageHeaderComponent, PeriodPickerComponent, SkeletonComponent],
  templateUrl: './prenomina.component.html',
  styleUrl: './prenomina.component.css',
})
export class PrenominaComponent implements OnInit {
  loading = true;
  closing = false;
  period: Period = periodPresets()[0].period;
  data: PayrollResponse | null = null;
  closedPeriods: PayrollPeriod[] = [];
  /** Pre-nómina cerrada que se está consultando (en lugar del cálculo al momento). */
  viewing: PayrollPeriod | null = null;

  salaryPeriods: Record<string, string> = {
    daily: 'diario',
    weekly: 'semanal',
    biweekly: 'quincenal',
    monthly: 'mensual',
  };

  constructor(
    public auth: AuthService,
    private nominaService: NominaService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.loadPayroll();
    this.loadPeriods();
  }

  get rows(): PayrollRow[] {
    return this.viewing?.rows ?? this.data?.rows ?? [];
  }

  get totals(): PayrollTotals | null {
    return this.viewing?.totals ?? this.data?.totals ?? null;
  }

  /** El periodo elegido ya terminó y no se cruza con uno cerrado. */
  get canClose(): boolean {
    return !!this.data && !this.data.closed_periods.length && this.period.to <= this.today();
  }

  loadPayroll(): void {
    this.nominaService.calculate(this.period).subscribe({
      next: (data) => {
        this.data = data;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  loadPeriods(): void {
    // La lista de cerrados no impide calcular: sus errores se ignoran
    this.nominaService.periods().subscribe({ next: (periods) => (this.closedPeriods = periods), error: () => {} });
  }

  changePeriod(period: Period): void {
    this.period = period;
    this.viewing = null;
    this.loadPayroll();
  }

  exportCsv(): void {
    const viewing = this.viewing;
    const request = viewing ? this.nominaService.downloadClosed(viewing) : this.nominaService.download(this.period);
    const filename = viewing
      ? `prenomina-${viewing.starts_on.slice(0, 10)}-${viewing.ends_on.slice(0, 10)}-cerrada.csv`
      : `prenomina-${this.period.from}-${this.period.to}.csv`;
    const done = this.dialog.processing();
    request.subscribe({
      next: (blob) => {
        done();
        saveBlob(blob, filename);
        this.toast.success('Ábrelo con Excel o Google Sheets.', {
          title: 'Pre-nómina descargada',
          icon: 'file-earmark-spreadsheet',
        });
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  async closePeriod(): Promise<void> {
    const period = this.period;
    const name = await this.dialog.prompt({
      title: 'Cerrar pre-nómina',
      text: `Del ${this.dateLabel(period.from)} al ${this.dateLabel(period.to)}. El cálculo quedará guardado y ya no se podrán cambiar checadas, justificaciones ni solicitudes de esas fechas. Solo el dueño puede reabrirla.`,
      inputLabel: 'Nombre (opcional)',
      placeholder: 'Ej. Primera quincena de septiembre',
      confirmText: 'Cerrar periodo',
    });
    if (name === null) {
      return;
    }
    this.closing = true;
    const done = this.dialog.processing();
    this.nominaService.closePeriod(period, name).subscribe({
      next: (closed) => {
        done();
        this.closing = false;
        this.toast.success(`${closed.name} quedó guardada.`, { title: 'Pre-nómina cerrada', icon: 'lock' });
        this.loadPayroll();
        this.loadPeriods();
      },
      error: (e) => {
        done();
        this.closing = false;
        this.toast.error(errorMessage(e), { title: 'No se cerró' });
      },
    });
  }

  viewClosed(period: Pick<PayrollPeriod, 'id'>): void {
    this.nominaService.closedPeriod(period.id).subscribe({
      next: (closed) => {
        this.viewing = closed;
        window.scrollTo({ top: 0, behavior: 'smooth' });
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  async reopen(period: PayrollPeriod): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Reabrir "${period.name}"?`,
      text: 'Se borrará el cálculo guardado y esas fechas se podrán modificar otra vez.',
      confirmText: 'Reabrir',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.nominaService.reopen(period.id).subscribe({
      next: ({ message }) => {
        done();
        this.toast.info(message, { title: 'Pre-nómina reabierta' });
        if (this.viewing?.id === period.id) {
          this.viewing = null;
        }
        this.loadPayroll();
        this.loadPeriods();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  /** "2026-09-15" → "15 sep 2026" (sin desfase por zona horaria). */
  dateLabel(value: string): string {
    const [y, m, d] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('es-MX', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      timeZone: 'UTC',
    }).format(new Date(Date.UTC(y, m - 1, d)));
  }

  private today(): string {
    return new Date().toLocaleDateString('en-CA');
  }
}
