import { NgFor, NgIf } from '@angular/common';
import { Component, Input, OnInit, ViewChild } from '@angular/core';
import { RouterLink } from '@angular/router';
import { from, switchMap } from 'rxjs';
import { EmployeeDetail, StatsPeriod } from '../../models';
import { AuthService } from '../../services/auth.service';
import { DialogService } from '../../services/dialog.service';
import { Catalogos, EmpleadoService } from '../../services/empleado.service';
import { ToastService } from '../../services/toast.service';
import { saveBlob } from '../../utils/download';
import { errorMessage } from '../../utils/error-message';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { VacationBalanceComponent } from '../shippets/vacation-balance/vacation-balance.component';
import { DetalleAccesoAppComponent } from './acceso-app/acceso-app.component';
import { DetalleBitacoraComponent } from './bitacora/bitacora.component';
import { DetalleCalendarioComponent } from './calendario/calendario.component';
import { DetalleCredencialComponent } from './credencial/credencial.component';
import { DetalleDatosComponent } from './datos/datos.component';
import { DetalleEstadisticasComponent } from './estadisticas/estadisticas.component';
import { DetalleHomeOfficeComponent } from './home-office/home-office.component';

/**
 * Detalle de un empleado: datos editables en su lugar, asistencia por semana,
 * mes o año, reporte PDF, credencial, acceso a la app, home office e historial.
 * Cada sección es un componente hijo; aquí se carga el empleado y, cuando un
 * hijo cambia algo, se recarga el empleado (`updated`) o solo la bitácora (`logged`).
 */
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
@Component({
  selector: 'app-empleado-detalle',
  standalone: true,
  imports: [
    HelpTipComponent,
    NgIf,
    NgFor,
    RouterLink,
    SkeletonComponent,
    VacationBalanceComponent,
    DetalleDatosComponent,
    DetalleCredencialComponent,
    DetalleAccesoAppComponent,
    DetalleHomeOfficeComponent,
    DetalleEstadisticasComponent,
    DetalleCalendarioComponent,
    DetalleBitacoraComponent,
  ],
  templateUrl: './empleado-detalle.component.html',
})
export class EmpleadoDetalleComponent implements OnInit {
  /** public_id cifrado; viene de la ruta /panel/empleados/:id */
  @Input() id = '';

  tab: 'asistencia' | 'dias' | 'historial' = 'asistencia';
  tabs = [
    { value: 'asistencia' as const, label: 'Asistencia', icon: 'calendar3' },
    { value: 'dias' as const, label: 'Días', icon: 'table' },
    { value: 'historial' as const, label: 'Historial', icon: 'clock-history' },
  ];

  sideTab: 'credencial' | 'app' | 'vacaciones' | 'home' = 'credencial';
  sideTabs = [
    { value: 'credencial' as const, label: 'Credencial', icon: 'qr-code' },
    { value: 'app' as const, label: 'App', icon: 'phone' },
    { value: 'vacaciones' as const, label: 'Vacaciones', icon: 'sun' },
    { value: 'home' as const, label: 'Home office', icon: 'house-door' },
  ];

  @ViewChild(DetalleCalendarioComponent) calendario?: DetalleCalendarioComponent;
  @ViewChild(DetalleBitacoraComponent) bitacora?: DetalleBitacoraComponent;
  @ViewChild(DetalleEstadisticasComponent) estadisticas?: DetalleEstadisticasComponent;

  loading = true;
  employee: EmployeeDetail | null = null;
  catalogos: Catalogos = { offices: [], shifts: [], areas: [] };

  constructor(
    public auth: AuthService,
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  /** Los empleados fuera del límite del plan se consultan, pero no se modifican. */
  get canEdit(): boolean {
    return this.auth.can('employees.manage') && !this.employee?.locked_by_plan;
  }

  get canPayroll(): boolean {
    return this.auth.can('payroll.manage') && this.auth.moduleEnabled('payroll');
  }

  ngOnInit(): void {
    this.loadEmployee();
    if (this.canEdit && this.auth.can('organization.manage')) {
      this.empleadoService.catalogos().subscribe({
        next: (catalogos) => (this.catalogos = catalogos),
        error: (e) => this.toast.error(errorMessage(e)),
      });
    }
  }

  loadEmployee(): void {
    this.empleadoService.detail(this.id).subscribe({
      next: (employee) => {
        this.employee = employee;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e), { title: 'No se pudo abrir el empleado' });
      },
    });
  }

  /** Un hijo guardó algo: datos frescos y su registro en la bitácora. */
  onUpdated(): void {
    this.loadEmployee();
    this.bitacora?.loadActivity();
  }

  /** Corrección desde el modal del día: cambian métricas e historial. */
  onAttendanceChanged(): void {
    this.estadisticas?.loadStats();
    this.bitacora?.loadActivity();
  }

  onLogged(): void {
    this.bitacora?.loadActivity();
  }

  /** PDF del periodo con la foto del calendario tal como se ve. */
  downloadReport(event: { period: StatsPeriod; date: string; label: string }): void {
    const employee = this.employee;
    if (!employee) {
      return;
    }
    // La foto del calendario tarda: "Procesando…" desde antes de pedir el PDF
    const done = this.dialog.processing();
    from(this.calendario ? this.calendario.capture() : Promise.resolve(null))
      .pipe(switchMap((capture) => this.empleadoService.report(employee.public_id, event.period, event.date, capture)))
      .subscribe({
        next: (blob) => {
          done();
          saveBlob(blob, `reporte-${employee.employee_code}-${event.date}.pdf`);
          this.toast.success(`Periodo: ${event.label}.`, { title: 'Reporte descargado', icon: 'file-earmark-pdf' });
          this.onLogged();
        },
        error: (e) => {
          done();
          this.toast.error(errorMessage(e));
        },
      });
  }
}
