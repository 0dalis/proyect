import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LEGAL } from '../../utils/legal';

@Component({
  selector: 'app-privacidad',
  standalone: true,
  imports: [RouterLink],
  templateUrl: './privacidad.component.html',
})
export class PrivacidadComponent {
  legal = LEGAL;
}
