import { CurrencyPipe, DatePipe, DecimalPipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnInit } from '@angular/core';
import { BonusProgress, MySummary } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { NominaService } from '../../../services/nomina.service';

/** Estilo de cada estado del bono (paleta de styles.css). */
const STATUS: Record<BonusProgress['status'], { label: string; icon: string; tone: string }> = {
  on_track: { label: 'Vas ganándolo', icon: 'check-circle-fill', tone: 'text-green-700 dark:text-green-400' },
  pending: { label: 'Aún puedes ganarlo', icon: 'hourglass-split', tone: 'text-neutral-500' },
  lost: { label: 'Ya no se gana este periodo', icon: 'x-circle-fill', tone: 'text-red-600 dark:text-red-400' },
  no_data: { label: 'Empieza a contar con tu primera checada', icon: 'hourglass', tone: 'text-neutral-500' },
  not_eligible: { label: 'Solo se gana trabajando el periodo completo', icon: 'dash-circle', tone: 'text-neutral-500' },
};

/**
 * Uso: <app-inicio-mi-mes [summary]="mine"></app-inicio-mi-mes>
 * "Mi asistencia este mes" del empleado: días trabajados, a tiempo, retardos
 * y faltas. Si la empresa usa bonos, muestra cómo va en cada uno con las
 * reglas reales (GET /me/bonus-progress), p. ej. "llevas 2 retardos: con 1
 * más bajas de $400 a $0".
 */
@Component({
  selector: 'app-inicio-mi-mes',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, CurrencyPipe, DatePipe, DecimalPipe],
  templateUrl: './inicio-mi-mes.component.html',
  styleUrl: '../inicio-bloque.css',
})
export class InicioMiMesComponent implements OnInit {
  @Input() summary!: MySummary;

  bonuses: BonusProgress[] = [];
  status = STATUS;

  constructor(
    private auth: AuthService,
    private nomina: NominaService,
  ) {}

  ngOnInit(): void {
    if (this.auth.moduleEnabled('bonuses')) {
      // Sin bonos visibles o sin módulo: la sección simplemente no aparece
      this.nomina.bonusProgress().subscribe({ next: ({ rules }) => (this.bonuses = rules), error: () => undefined });
    }
  }

  /**
   * Porcentaje de la barra: cuánto del margen lleva usado. Con límite 2,
   * llevar 2 es 2/3 (aún lo gana); pasar el límite llena la barra.
   */
  usage(bonus: BonusProgress): number {
    if (bonus.value === null || bonus.limit === null) return 0;
    return Math.min(100, Math.round((bonus.value / (bonus.limit + 1)) * 100));
  }

  /** Cuántas más le quedan antes de perder (o bajar de escalón). */
  remaining(bonus: BonusProgress): number | null {
    return bonus.value === null || bonus.limit === null ? null : Math.max(0, bonus.limit - bonus.value);
  }
}
