import { NgFor, NgIf } from '@angular/common';
import { Component, Input, OnChanges } from '@angular/core';
import { ChartComponent, PieSlice } from '../chart/chart.component';

export interface PieChartSlice {
  key: string;
  label: string;
  value: number;
  /** Hex o variable CSS. */
  color: string;
  /** Icono de Bootstrap Icons en la leyenda, para no depender solo del color. */
  icon: string;
}

/**
 * Uso:
 *   <app-pie-chart [slices]="rebanadas" description="Estado del equipo hoy" [height]="240" unit=" empleados"></app-pie-chart>
 *
 * Inputs: slices: PieChartSlice[] (obligatorio), description ('Distribución'), height (240), unit ('').
 * Pastel con leyenda propia (cantidad y %) y botón "Ver tabla". Las rebanadas
 * en cero no se dibujan, pero sí aparecen en la tabla.
 */
@Component({
  selector: 'app-pie-chart',
  standalone: true,
  imports: [NgFor, NgIf, ChartComponent],
  templateUrl: './pie-chart.component.html',
  styleUrl: './pie-chart.component.css',
})
export class PieChartComponent implements OnChanges {
  @Input() slices: PieChartSlice[] = [];
  @Input() description = 'Distribución';
  @Input() height = 240;
  @Input() unit = '';

  showTable = false;
  total = 0;
  visible: PieChartSlice[] = [];
  chartSlices: PieSlice[] = [];

  ngOnChanges(): void {
    this.total = this.slices.reduce((sum, s) => sum + s.value, 0);
    this.visible = this.slices.filter((s) => s.value > 0);
    this.chartSlices = this.visible.map(({ label, value, color }) => ({ label, value, color }));
  }

  percent(value: number): number {
    return this.total ? Math.round((value / this.total) * 100) : 0;
  }
}
