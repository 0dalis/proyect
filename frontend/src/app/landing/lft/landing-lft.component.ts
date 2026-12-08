import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

/**
 * "Hecho para la LFT": solo reglas que el sistema ya aplica (backend/app/Traits/functions.php).
 * Si cambia un cálculo, cambia también su texto aquí.
 */
@Component({
  selector: 'app-landing-lft',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-lft.component.html',
})
export class LandingLftComponent {
  readonly rules = [
    {
      art: 'Art. 76',
      icon: 'airplane',
      title: 'Vacaciones dignas',
      text: '12 días al primer año y suben según la antigüedad. Cada empleado ve su saldo en la app.',
    },
    {
      art: 'Arts. 74 y 75',
      icon: 'calendar-heart',
      title: 'Días festivos',
      text: 'Cargas los descansos obligatorios del año con un botón. Si alguien trabaja uno, se le paga doble adicional.',
    },
    {
      art: 'Arts. 67 y 68',
      icon: 'clock-history',
      title: 'Tiempo extra',
      text: 'Las primeras 9 horas a la semana se pagan al doble y el resto al triple.',
    },
    {
      art: 'Art. 69',
      icon: 'calendar-week',
      title: 'Séptimo día',
      text: 'Si lo activas, cada falta sin justificar descuenta además la parte proporcional del día de descanso.',
    },
    {
      art: 'Art. 107',
      icon: 'shield-check',
      title: 'Sin multas',
      text: 'Nunca descuenta montos fijos por retardo o falta. Los bonos de puntualidad se ganan, no se quitan del sueldo.',
    },
  ];
}
