import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LEGAL } from '../../utils/legal';

@Component({
  selector: 'app-terminos',
  standalone: true,
  imports: [RouterLink],
  templateUrl: './terminos.component.html',
})
export class TerminosComponent {
  legal = LEGAL;
}
