import { Component, Input, OnInit } from '@angular/core';
import { ActivityLogEntry } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { ActivityTimelineComponent } from '../../shippets/activity-timeline/activity-timeline.component';
import { PAGE_SIZES, PaginatorComponent } from '../../shippets/paginator/paginator.component';

/**
 * Historial del empleado: cambios a su expediente, justificaciones, descargas
 * y lo que hizo en el sistema. El padre llama a `loadActivity()` tras cada cambio.
 *   <app-detalle-bitacora [key]="e.public_id"></app-detalle-bitacora>
 */
@Component({
  selector: 'app-detalle-bitacora',
  standalone: true,
  imports: [ActivityTimelineComponent, PaginatorComponent],
  templateUrl: './bitacora.component.html',
})
export class DetalleBitacoraComponent implements OnInit {
  @Input() key = '';

  entries: ActivityLogEntry[] = [];
  actions: Record<string, string> = {};
  page = 1;
  lastPage = 1;
  total = 0;
  perPage = PAGE_SIZES[0];

  constructor(private empleadoService: EmpleadoService) {}

  ngOnInit(): void {
    this.loadActivity();
  }

  loadActivity(page = 1): void {
    this.empleadoService.activity(this.key, page, this.perPage).subscribe({
      next: (result) => {
        this.entries = result.data;
        this.actions = result.actions;
        this.page = result.current_page;
        this.lastPage = result.last_page;
        this.total = result.total;
      },
      // El historial no es crítico para usar la pantalla
      error: () => {},
    });
  }
}
