import { Component } from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { CookieBannerComponent } from './content/shippets/cookie-banner/cookie-banner.component';
import { ToastContainerComponent } from './content/shippets/toast-container/toast-container.component';
import { IdleService } from './services/idle.service';
import { ThemeService } from './services/theme.service';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [RouterOutlet, ToastContainerComponent, CookieBannerComponent],
  templateUrl: './app.component.html',
  styleUrl: './app.component.css',
})
export class AppComponent {
  // Se crean al arrancar: el tema se aplica y el cierre por inactividad queda vigilando
  constructor(
    private theme: ThemeService,
    private idle: IdleService,
  ) {}
}
