import { NgFor, NgIf, NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, ElementRef, Input, ViewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import { HelpTipComponent } from '../help-tip/help-tip.component';

export interface InlineOption {
  value: string | number;
  label: string;
}

export type InlineFieldType = 'text' | 'email' | 'tel' | 'date' | 'number' | 'select' | 'pin';

/**
 * Uso:
 *   <app-inline-field label="Puesto" [value]="empleado.position" [save]="saveField('position')"></app-inline-field>
 *
 *   // en el componente: devuelve la función que guarda; si el Observable falla, el campo sigue abierto
 *   saveField(field: string) {
 *     return (value: string) => this.empleadoService.update(id, { [field]: value }).pipe(tap(...));
 *   }
 *
 * Inputs: label (obligatorio), value, type: 'text' | 'email' | 'tel' | 'date' | 'number' | 'select' | 'pin' ('text'),
 *         options: InlineOption[] (para select), display (texto a mostrar si difiere del valor),
 *         placeholder, editable (true), help (texto del "?" junto a la etiqueta),
 *         save: (value: string) => Observable<unknown>.
 * Un lápiz junto a la etiqueta abre el campo; Enter guarda y Escape cancela.
 * Quien lo usa muestra el error (toast) dentro de su Observable.
 */
@Component({
  selector: 'app-inline-field',
  standalone: true,
  imports: [NgIf, NgFor, NgSwitch, NgSwitchCase, NgSwitchDefault, FormsModule, HelpTipComponent],
  templateUrl: './inline-field.component.html',
  styleUrl: './inline-field.component.css',
})
export class InlineFieldComponent {
  @Input() label = '';
  @Input() value: string | number | null | undefined = null;
  @Input() type: InlineFieldType = 'text';
  @Input() options: InlineOption[] = [];
  @Input() display?: string | null;
  @Input() placeholder = '';
  @Input() editable = true;
  @Input() help?: string;
  @Input() save?: (value: string) => Observable<unknown>;

  @ViewChild('field') field?: ElementRef<HTMLInputElement | HTMLSelectElement>;

  editing = false;
  saving = false;
  draft = '';

  get shown(): string {
    if (this.display) {
      return this.display;
    }
    const value = this.value;
    if (this.type === 'pin') {
      return '••••';
    }
    if (this.type === 'select') {
      return this.options.find((o) => String(o.value) === String(value))?.label ?? '—';
    }
    if (this.type === 'date' && value) {
      return new Date(`${String(value).slice(0, 10)}T12:00:00`).toLocaleDateString('es-MX', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
      });
    }
    return value === null || value === undefined || value === '' ? '—' : String(value);
  }

  start(): void {
    const value = this.value;
    this.draft =
      this.type === 'pin' ? '' : this.type === 'date' ? String(value ?? '').slice(0, 10) : String(value ?? '');
    this.editing = true;
    setTimeout(() => this.field?.nativeElement.focus());
  }

  cancel(): void {
    this.editing = false;
  }

  commit(): void {
    if (!this.save || this.saving) {
      return;
    }
    const current = String(this.value ?? '').slice(0, this.type === 'date' ? 10 : undefined);
    if (this.type !== 'pin' && this.draft === current) {
      this.editing = false;
      return;
    }
    this.saving = true;
    this.save(this.draft).subscribe({
      next: () => {
        this.saving = false;
        this.editing = false;
      },
      error: () => {
        // El padre muestra el error; el campo queda abierto para corregir
        this.saving = false;
        setTimeout(() => this.field?.nativeElement.focus());
      },
    });
  }
}
