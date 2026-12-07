import { NgFor } from '@angular/common';
import { Component, EventEmitter, Input, Output } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Period, periodPresets } from '../../../utils/period';

/**
 * Uso:
 *   <app-period-picker [(period)]="periodo" (periodChange)="loadX()">
 *     <button class="btn">Extra a la derecha (proyectado)</button>
 *   </app-period-picker>
 *
 * Inputs: period: Period ({ from: 'YYYY-MM-DD', to: 'YYYY-MM-DD' }, obligatorio); presets (opcional).
 * Outputs: periodChange: Period → al elegir quincena/mes o cambiar una fecha.
 */
@Component({
  selector: 'app-period-picker',
  standalone: true,
  imports: [NgFor, FormsModule],
  templateUrl: './period-picker.component.html',
  styleUrl: './period-picker.component.css',
})
export class PeriodPickerComponent {
  @Input() period: Period = { from: '', to: '' };
  @Output() periodChange = new EventEmitter<Period>();

  /** Atajos (por omisión, quincenas y meses de nómina). */
  @Input() presets = periodPresets();

  isActive(preset: Period): boolean {
    return preset.from === this.period.from && preset.to === this.period.to;
  }

  set(period: Period): void {
    this.period = period;
    this.periodChange.emit(period);
  }
}
