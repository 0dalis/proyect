import { NgFor, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { RouterLink } from '@angular/router';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { Area, Metrics, ReportRow } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ReporteService } from '../../services/reporte.service';
import { ToastService } from '../../services/toast.service';
import { saveBlob } from '../../utils/download';
import { errorMessage } from '../../utils/error-message';
import { Period, periodPresets } from '../../utils/period';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PeriodPickerComponent } from '../shippets/period-picker/period-picker.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { canAccess } from '../../guard/access.guard';

interface Column {
  key: keyof Metrics;
  label: string;
  /** A partir de este valor se marca con "!". */
  warnAt?: number;
}

@Component({
  selector: 'app-reportes',
  standalone: true,
  imports: [NgIf, NgFor, ReactiveFormsModule, RouterLink, PageHeaderComponent, PeriodPickerComponent, SkeletonComponent, PaginatorComponent],
  templateUrl: './reportes.component.html',
  styleUrl: './reportes.component.css',
})
export class ReportesComponent implements OnInit {
  loading = true;
  period: Period = periodPresets()[0].period;
  rows: ReportRow[] = [];
  /** El reporte llega completo; se pagina aquí (la descarga siempre lleva todo). */
  page = 1;
  perPage = PAGE_SIZES[0];

  get pagedRows(): ReportRow[] {
    return this.rows.slice((this.page - 1) * this.perPage, this.page * this.perPage);
  }

  get lastPage(): number {
    return Math.max(1, Math.ceil(this.rows.length / this.perPage));
  }
  areas: Area[] = [];
  areaControl = new FormControl<number | null>(null);

  /** Botón a Reportes programados: mismas reglas que su ruta. */
  get canSchedule(): boolean {
    return canAccess(this.auth, { permission: 'reports.view', module: 'scheduled_reports', roles: ['owner', 'admin'] });
  }

  columns: Column[] = [
    { key: 'scheduled_days', label: 'Laborables' },
    { key: 'worked_days', label: 'Trabajados' },
    { key: 'on_time', label: 'A tiempo' },
    { key: 'lates', label: 'Retardos' },
    { key: 'unjustified_lates', label: 'Sin justificar', warnAt: 3 },
    { key: 'absences', label: 'Faltas' },
    { key: 'unjustified_absences', label: 'Sin justificar', warnAt: 1 },
    { key: 'early_leaves', label: 'Salidas antic.' },
    { key: 'excused_days', label: 'Vac./permiso' },
    { key: 'minutes_late', label: 'Min. tarde' },
  ];

  constructor(
    private reporteService: ReporteService,
    private organizacionService: OrganizacionService,
    private auth: AuthService,
    private toast: ToastService,
    private dialog: DialogService,
  ) {}

  ngOnInit(): void {
    this.loadRows();
    this.areaControl.valueChanges.subscribe(() => this.loadRows());
    if (this.auth.can('organization.manage')) {
      this.organizacionService.areas().subscribe({
        next: (areas) => (this.areas = areas),
        error: (e) => this.toast.error(errorMessage(e)),
      });
    }
  }

  loadRows(): void {
    this.loading = true;
    this.reporteService.attendance(this.period, this.areaControl.value).subscribe({
      next: (rows) => {
        this.rows = rows;
        this.page = 1;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  changePeriod(period: Period): void {
    this.period = period;
    this.loadRows();
  }

  exportCsv(): void {
    const done = this.dialog.processing();
    this.reporteService.downloadAttendance(this.period, this.areaControl.value).subscribe({
      next: (blob) => {
        done();
        saveBlob(blob, `asistencia-${this.period.from}-${this.period.to}.csv`);
        this.toast.success('Ábrelo con Excel o Google Sheets.', {
          title: 'Reporte descargado',
          icon: 'file-earmark-spreadsheet',
        });
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }
}
