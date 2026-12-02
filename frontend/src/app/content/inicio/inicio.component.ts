import { DatePipe, NgIf } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { RouterLink } from '@angular/router';
import { map } from 'rxjs';
import { AttendanceRecord, DashboardData, EmployeeRequest, MySummary } from '../../models';
import { AsistenciaService } from '../../services/asistencia.service';
import { AuthService } from '../../services/auth.service';
import { DashboardService } from '../../services/dashboard.service';
import { PerfilService } from '../../services/perfil.service';
import { SolicitudService } from '../../services/solicitud.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { WeatherHeroComponent } from '../shippets/weather-hero/weather-hero.component';
import { InicioEquipoComponent } from './inicio-equipo/inicio-equipo.component';
import { InicioMesComponent } from './inicio-mes/inicio-mes.component';
import { InicioMiMesComponent } from './inicio-mi-mes/inicio-mi-mes.component';
import { InicioRecientesComponent } from './inicio-recientes/inicio-recientes.component';

/**
 * Inicio del panel. Quien no es empleado ve al equipo (el día, el mes y las
 * tendencias); el empleado ve "mi mes". Todos ven las últimas checadas y
 * solicitudes. Cada bloque es un componente hijo de esta carpeta.
 */
@Component({
  selector: 'app-inicio',
  standalone: true,
  imports: [
    NgIf,
    DatePipe,
    RouterLink,
    SkeletonComponent,
    WeatherHeroComponent,
    InicioMiMesComponent,
    InicioEquipoComponent,
    InicioMesComponent,
    InicioRecientesComponent,
  ],
  templateUrl: './inicio.component.html',
  styleUrl: './inicio.component.css',
})
export class InicioComponent implements OnInit {
  loading = true;
  today = new Date();
  data: DashboardData | null = null;
  mine: MySummary | null = null;
  records: AttendanceRecord[] = [];
  requests: EmployeeRequest[] = [];

  constructor(
    public auth: AuthService,
    private dashboardService: DashboardService,
    private asistenciaService: AsistenciaService,
    private solicitudService: SolicitudService,
    private perfilService: PerfilService,
    private toast: ToastService,
  ) {}

  get firstName(): string {
    return this.auth.user?.name.split(' ')[0] ?? '';
  }

  get seesTeam(): boolean {
    return this.auth.user?.role !== 'employee';
  }

  ngOnInit(): void {
    this.loadDashboard();
  }

  loadDashboard(): void {
    const day = this.today.toLocaleDateString('en-CA');
    this.dashboardService.get().subscribe({
      next: (dashboard) => {
        this.data = dashboard;
        if (this.auth.user?.employee) {
          this.loadMine();
        } else {
          this.loading = false;
        }
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
    // Checadas y solicitudes llegan aparte (después del tablero): no lo retrasan
    this.asistenciaService
      .list({ per_page: 8, from: day, to: day })
      .pipe(map((page) => page.data))
      .subscribe({ next: (records) => (this.records = records) });
    this.solicitudService.list({ status: this.seesTeam ? 'pending' : '', per_page: 8 }).subscribe({
      // El equipo ve solo las que puede revisar; el empleado, las suyas
      next: (requests) => (this.requests = this.seesTeam ? requests.data.filter((r) => r.can_review) : requests.data),
    });
  }

  loadMine(): void {
    this.perfilService.summary().subscribe({
      next: (summary) => {
        this.mine = summary;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }
}
