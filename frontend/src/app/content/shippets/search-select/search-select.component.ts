import { NgFor, NgIf } from '@angular/common';
import { Component, ElementRef, HostListener, Input, ViewChild, forwardRef } from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';

export interface SearchOption {
  value: unknown;
  label: string;
  /** Texto extra que también se busca (código, área…). */
  hint?: string;
}

/** Quita acentos y mayúsculas: "José" se encuentra con "jose". */
function normalize(text: string): string {
  return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

let nextId = 0;

/**
 * Select con búsqueda en vivo (como bootstrap-select con liveSearch), para listas largas.
 * Funciona con formControlName / ngModel; con [multiple] el valor es un arreglo.
 *   <app-search-select formControlName="employee_id" [options]="opts" placeholder="Elige un empleado"></app-search-select>
 *   <app-search-select formControlName="employee_ids" [options]="opts" [multiple]="true"></app-search-select>
 */
@Component({
  selector: 'app-search-select',
  standalone: true,
  imports: [NgIf, NgFor],
  providers: [{ provide: NG_VALUE_ACCESSOR, useExisting: forwardRef(() => SearchSelectComponent), multi: true }],
  host: { class: 'relative block' },
  template: `
    <button
      #trigger
      type="button"
      class="field flex items-center gap-2 text-left"
      [class.invalid]="invalid"
      [disabled]="disabled"
      role="combobox"
      aria-haspopup="listbox"
      [attr.aria-expanded]="open"
      [attr.aria-controls]="listId"
      [attr.aria-label]="ariaLabel || null"
      [attr.id]="inputId || null"
      (click)="toggle()"
      (keydown)="onTriggerKey($event)"
    >
      <span class="min-w-0 flex-1 truncate" [class.text-neutral-400]="!summary">{{ summary || placeholder }}</span>
      <i class="bi bi-chevron-down text-xs text-neutral-400 transition-transform" [class.rotate-180]="open" aria-hidden="true"></i>
    </button>

    <div
      *ngIf="open"
      class="absolute inset-x-0 top-full z-40 mt-1 overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-lg dark:border-neutral-700 dark:bg-neutral-900"
    >
      <div class="relative border-b border-neutral-100 p-2 dark:border-neutral-800">
        <i class="bi bi-search pointer-events-none absolute top-1/2 left-4.5 -translate-y-1/2 text-xs text-neutral-400" aria-hidden="true"></i>
        <input
          #search
          type="search"
          class="field !py-1.5 !pl-8 text-sm"
          placeholder="Buscar…"
          aria-label="Buscar en la lista"
          autocomplete="off"
          [attr.aria-controls]="listId"
          [attr.aria-activedescendant]="filtered.length ? listId + '-' + active : null"
          [value]="query"
          (input)="onQuery($any($event.target).value)"
          (keydown)="onSearchKey($event)"
        />
      </div>
      <ul
        [id]="listId"
        role="listbox"
        class="max-h-60 overflow-y-auto py-1"
        [attr.aria-multiselectable]="multiple || null"
      >
        <li
          *ngFor="let option of filtered; let i = index; trackBy: trackByValue"
          [id]="listId + '-' + i"
          role="option"
          [attr.aria-selected]="isSelected(option)"
          class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm"
          [class]="i === active ? 'bg-neutral-100 dark:bg-neutral-800' : ''"
          (mousemove)="active = i"
          (mousedown)="$event.preventDefault()"
          (click)="choose(option)"
        >
          <i
            *ngIf="multiple"
            class="bi text-blue-600"
            [class.bi-check-square-fill]="isSelected(option)"
            [class.bi-square]="!isSelected(option)"
            [class.text-neutral-400]="!isSelected(option)"
            aria-hidden="true"
          ></i>
          <span class="min-w-0 flex-1 truncate" [class.font-semibold]="!multiple && isSelected(option)">{{ option.label }}</span>
          <span *ngIf="option.hint" class="shrink-0 text-xs text-neutral-500">{{ option.hint }}</span>
          <i *ngIf="!multiple && isSelected(option)" class="bi bi-check2 text-blue-600" aria-hidden="true"></i>
        </li>
        <li *ngIf="!filtered.length" class="px-3 py-3 text-center text-sm text-neutral-500">Sin resultados</li>
      </ul>
      <div
        *ngIf="multiple"
        class="flex items-center justify-between border-t border-neutral-100 px-3 py-2 text-xs text-neutral-500 dark:border-neutral-800"
      >
        <span>{{ selectedValues.length }} seleccionado(s)</span>
        <button *ngIf="selectedValues.length" type="button" class="cursor-pointer text-blue-600 hover:underline" (click)="clear()">
          Quitar todos
        </button>
      </div>
    </div>
  `,
})
export class SearchSelectComponent implements ControlValueAccessor {
  @Input() options: SearchOption[] = [];
  @Input() multiple = false;
  @Input() placeholder = 'Elige una opción';
  @Input() ariaLabel = '';
  /** id del botón, para que un <label for> lo apunte. */
  @Input() inputId = '';
  @Input() invalid = false;

  @ViewChild('trigger') trigger?: ElementRef<HTMLButtonElement>;
  @ViewChild('search') set searchInput(input: ElementRef<HTMLInputElement> | undefined) {
    input?.nativeElement.focus();
  }

  listId = `search-select-${nextId++}`;
  open = false;
  disabled = false;
  query = '';
  active = 0;
  private value: unknown = null;
  private onChange: (value: unknown) => void = () => {};
  private onTouched: () => void = () => {};

  constructor(private host: ElementRef<HTMLElement>) {}

  get selectedValues(): unknown[] {
    return this.multiple ? ((this.value as unknown[]) ?? []) : this.value == null ? [] : [this.value];
  }

  get summary(): string {
    const chosen = this.options.filter((o) => this.selectedValues.includes(o.value));
    if (!chosen.length) {
      return '';
    }
    return chosen.length <= 2 ? chosen.map((o) => o.label).join(', ') : `${chosen.length} seleccionados`;
  }

  get filtered(): SearchOption[] {
    const terms = normalize(this.query.trim()).split(/\s+/).filter(Boolean);
    return terms.length
      ? this.options.filter((o) => {
          const text = normalize(`${o.label} ${o.hint ?? ''}`);
          return terms.every((t) => text.includes(t));
        })
      : this.options;
  }

  /** Para *ngFor: identifica cada elemento por su posición/clave y no lo recrea en cada ciclo (si no, se pierden clics). */
  trackByValue = (_: number, option: SearchOption) => option.value;

  isSelected(option: SearchOption): boolean {
    return this.selectedValues.includes(option.value);
  }

  toggle(): void {
    this.open ? this.close() : this.openPanel();
  }

  private openPanel(): void {
    if (this.disabled) {
      return;
    }
    this.query = '';
    this.open = true;
    const index = this.options.findIndex((o) => this.isSelected(o));
    this.active = Math.max(0, index);
  }

  close(focusTrigger = false): void {
    if (!this.open) {
      return;
    }
    this.open = false;
    this.onTouched();
    if (focusTrigger) {
      this.trigger?.nativeElement.focus();
    }
  }

  onQuery(text: string): void {
    this.query = text;
    this.active = 0;
  }

  choose(option: SearchOption): void {
    if (this.multiple) {
      const values = this.selectedValues;
      this.value = values.includes(option.value) ? values.filter((v) => v !== option.value) : [...values, option.value];
      this.onChange(this.value);
    } else {
      this.value = option.value;
      this.onChange(this.value);
      this.close(true);
    }
  }

  clear(): void {
    this.value = [];
    this.onChange(this.value);
  }

  onTriggerKey(event: KeyboardEvent): void {
    if (['ArrowDown', 'ArrowUp'].includes(event.key) && !this.open) {
      event.preventDefault();
      this.openPanel();
    }
  }

  onSearchKey(event: KeyboardEvent): void {
    const count = this.filtered.length;
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      this.active = count ? (this.active + 1) % count : 0;
      this.scrollActive();
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      this.active = count ? (this.active - 1 + count) % count : 0;
      this.scrollActive();
    } else if (event.key === 'Enter') {
      // Que Enter no envíe el formulario de fondo
      event.preventDefault();
      const option = this.filtered[this.active];
      if (option) {
        this.choose(option);
      }
    } else if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      this.close(true);
    } else if (event.key === 'Tab') {
      this.close();
    }
  }

  private scrollActive(): void {
    queueMicrotask(() => document.getElementById(`${this.listId}-${this.active}`)?.scrollIntoView({ block: 'nearest' }));
  }

  /** Clic fuera del componente: se cierra. */
  @HostListener('document:mousedown', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (this.open && !this.host.nativeElement.contains(event.target as Node)) {
      this.close();
    }
  }

  writeValue(value: unknown): void {
    this.value = this.multiple ? (Array.isArray(value) ? value : []) : value;
  }

  registerOnChange(fn: (value: unknown) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(disabled: boolean): void {
    this.disabled = disabled;
  }
}
