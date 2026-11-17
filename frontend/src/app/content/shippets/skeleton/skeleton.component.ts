import { NgFor, NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, Input } from '@angular/core';

export type SkeletonType = 'table' | 'cards' | 'chart' | 'lines' | 'detail' | 'list';

/**
 * Uso:
 *   <app-skeleton *ngIf="loading" type="table" [rows]="6"></app-skeleton>
 *
 * Inputs: type: 'table' | 'cards' | 'chart' | 'lines' | 'detail' | 'list' (por omisión 'lines'),
 *         rows (5), columns (5, tipo table), cards (4, tipo cards).
 * Formas grises con un brillo que las recorre mientras llegan los datos.
 */
@Component({
  selector: 'app-skeleton',
  standalone: true,
  imports: [NgFor, NgSwitch, NgSwitchCase, NgSwitchDefault],
  templateUrl: './skeleton.component.html',
  styleUrl: './skeleton.component.css',
  host: { role: 'status', 'aria-live': 'polite', 'aria-busy': 'true' },
})
export class SkeletonComponent {
  @Input() type: SkeletonType = 'lines';
  @Input() rows = 5;
  @Input() columns = 5;
  @Input() cards = 4;

  bars = [40, 65, 50, 80, 55, 70, 45, 90, 60, 75, 50, 85, 65, 55];

  list(count: number): number[] {
    return Array.from({ length: count }, (_, i) => i);
  }

  /** Anchos variados para que las líneas no se vean idénticas. */
  width(index: number, base = 60): string {
    return `${base + ((index * 37) % 35)}%`;
  }
}
