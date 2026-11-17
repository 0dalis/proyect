import { NgIf } from '@angular/common';
import { Component, Input, OnInit } from '@angular/core';
import { ActivityLogEntry } from '../../../models';
import { EmpleadoService } from '../../../services/empleado.service';
import { ActivityTimelineComponent } from '../../shippets/activity-timeline/activity-timeline.component';

/**
 * Historial del empleado: cambios a su expediente, justificaciones, descargas
 * y lo que hizo en el sistema. El padre llama a `loadActivity()` tras cada cambio.
 *   <app-detalle-bitacora [key]="e.public_id"></app-detalle-bitacora>
 */
@Component({
  selector: 'app-detalle-bitacora',
  standalone: true,
  imports: [NgIf, ActivityTimelineComponent],
  templateUrl: './bitacora.component.html',
})
export class DetalleBitacoraComponent implements OnInit {
  @Input() key = '';

  open = false;

  entries: ActivityLogEntry[] = [];
  actions: Record<string, string> = {};
  page = 1;
  lastPage = 1;

  constructor(private empleadoService: EmpleadoService) {}

  ngOnInit(): void {
    this.loadActivity();
  }

  loadActivity(page = 1): void {
    this.empleadoService.activity(this.key, page).subscribe({
      next: (result) => {
        this.entries = page === 1 ? result.data : [...this.entries, ...result.data];
        this.actions = result.actions;
        this.page = result.current_page;
        this.lastPage = result.last_page;
      },
      // El historial no es crítico para usar la pantalla
      error: () => {},
    });
  }
}
