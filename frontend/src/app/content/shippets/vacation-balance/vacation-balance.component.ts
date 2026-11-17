import { NgIf } from '@angular/common';
import { Component, Input } from '@angular/core';
import { VacationBalance } from '../../../models';

/**
 * Uso:
 *   <app-vacation-balance [balance]="saldo" [compact]="true"></app-vacation-balance>
 *
 * Inputs: balance: VacationBalance (obligatorio), compact (false; versión corta para formularios).
 * Saldo del año de servicio (art. 76 LFT): días que le tocan, usados, por aprobar y disponibles.
 */
@Component({
  selector: 'app-vacation-balance',
  standalone: true,
  imports: [NgIf],
  templateUrl: './vacation-balance.component.html',
  styleUrl: './vacation-balance.component.css',
})
export class VacationBalanceComponent {
  @Input() balance!: VacationBalance;
  @Input() compact = false;

  get usedPercent(): number {
    return this.percent(this.balance.used);
  }

  get pendingPercent(): number {
    return this.percent(this.balance.pending);
  }

  /** "2027-07-01" → "1 de julio de 2027" (sin desfase por zona horaria). */
  date(value: string | null): string {
    if (!value) {
      return '';
    }
    const [y, m, d] = value.slice(0, 10).split('-').map(Number);
    return new Intl.DateTimeFormat('es-MX', {
      day: 'numeric',
      month: 'long',
      year: 'numeric',
      timeZone: 'UTC',
    }).format(new Date(Date.UTC(y, m - 1, d)));
  }

  private percent(days: number): number {
    const entitled = this.balance.entitled;
    return entitled ? Math.min(100, Math.round((days / entitled) * 100)) : 0;
  }
}
