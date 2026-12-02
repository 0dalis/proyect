import { NgFor, NgIf } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';

/** Opciones de "Mostrar N"; la primera es el valor por defecto de quien lo use. */
export const PAGE_SIZES = [5, 10, 15, 20];

/**
 * Paginador: "Mostrar N" + anterior / "Página X de Y" / siguiente.
 * Se oculta si todo cabe en la página más chica.
 *   <app-paginator [page]="page" [lastPage]="lastPage" [total]="total" [perPage]="perPage"
 *     (pageChange)="goTo($event)" (perPageChange)="setPerPage($event)"></app-paginator>
 */
@Component({
  selector: 'app-paginator',
  standalone: true,
  imports: [NgIf, NgFor],
  template: `
    <nav *ngIf="total > 0" class="flex flex-wrap items-center justify-between gap-2" aria-label="Paginación">
      <label class="flex items-center gap-2 text-xs text-neutral-500">
        Mostrar
        <select class="w-auto py-1 text-xs" [value]="perPage" (change)="perPageChange.emit(+$any($event.target).value)">
          <option *ngFor="let size of sizes" [value]="size" [selected]="size === perPage">{{ size }}</option>
        </select>
        de {{ total }}
      </label>
      <div class="flex items-center gap-2">
        <button type="button" class="btn px-2.5 py-1 text-xs" [disabled]="page <= 1" (click)="pageChange.emit(page - 1)" aria-label="Página anterior">
          <i class="bi bi-chevron-left"></i>
        </button>
        <span class="text-xs text-neutral-500 tabular-nums" aria-live="polite">Página {{ page }} de {{ lastPage }}</span>
        <button type="button" class="btn px-2.5 py-1 text-xs" [disabled]="page >= lastPage" (click)="pageChange.emit(page + 1)" aria-label="Página siguiente">
          <i class="bi bi-chevron-right"></i>
        </button>
      </div>
    </nav>
  `,
})
export class PaginatorComponent {
  @Input() page = 1;
  @Input() lastPage = 1;
  @Input() total = 0;
  @Input() perPage = PAGE_SIZES[0];
  @Output() pageChange = new EventEmitter<number>();
  @Output() perPageChange = new EventEmitter<number>();

  sizes = PAGE_SIZES;
}
