import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { LEGAL, LEGAL_LINKS } from '../utils/legal';

/** Marco común de términos, privacidad y cookies. */
@Component({
  selector: 'app-legal',
  standalone: true,
  imports: [NgFor, RouterOutlet, RouterLink, RouterLinkActive, ThemeToggleComponent],
  templateUrl: './legal.component.html',
  styleUrls: ['./legal.component.css', '../landing/ios-palette.css'],
})
export class LegalComponent {
  legal = LEGAL;
  links = LEGAL_LINKS;
  year = new Date().getFullYear();
}
