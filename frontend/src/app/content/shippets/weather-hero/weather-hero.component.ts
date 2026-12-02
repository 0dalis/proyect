import { NgIf } from '@angular/common';
import { Component, Input, OnInit } from '@angular/core';
import { AuthService } from '../../../services/auth.service';
import { WeatherPosition, WeatherService, WeatherState } from '../../../services/weather.service';

const KIND_ICONS: Record<string, string> = {
  'clear-day': 'bi-sun-fill',
  'clear-night': 'bi-moon-stars-fill',
  cloudy: 'bi-clouds-fill',
  fog: 'bi-cloud-fog2-fill',
  rain: 'bi-cloud-rain-heavy-fill',
  storm: 'bi-cloud-lightning-rain-fill',
  snow: 'bi-snow',
};

/**
 * Uso:
 *   <app-weather-hero heading="Hola, Ana" description="Resumen de hoy">
 *     <a class="btn" routerLink="...">acción a la derecha (proyectada)</a>
 *   </app-weather-hero>
 *
 * Inputs: heading (obligatorio), description (opcional), location (ubicación fija, sin
 * pedir geolocalización ni "usar mi ubicación": la usa el kiosko con su oficina).
 * Encabezado del inicio con el clima real (Open-Meteo + geolocalización) de
 * fondo, estilo app Clima de iOS. Si el clima no carga, queda un degradado neutro.
 */
@Component({
  selector: 'app-weather-hero',
  standalone: true,
  imports: [NgIf],
  templateUrl: './weather-hero.component.html',
  styleUrl: './weather-hero.component.css',
})
export class WeatherHeroComponent implements OnInit {
  @Input() heading = '';
  @Input() description?: string | null;
  @Input() location?: WeatherPosition | null;

  weather: WeatherState | null = null;
  loading = true;
  /** El video ya puede reproducirse: aparece con un fundido sobre la imagen. */
  videoReady = false;

  constructor(
    private weatherService: WeatherService,
    private auth: AuthService,
  ) {}

  ngOnInit(): void {
    this.loadWeather();
  }

  /**
   * Se usa la oficina o CDMX porque no hubo geolocalización: se ofrece
   * "usar mi ubicación". Al empleado no, él siempre ve el de su oficina.
   */
  get notice(): boolean {
    return !this.location && !!this.weather && this.weather.source !== 'device' && this.auth.user?.role !== 'employee';
  }

  get icon(): string {
    return (this.weather && KIND_ICONS[this.weather.kind]) || 'bi-cloud-fill';
  }

  hasTemp(w: WeatherState): boolean {
    return Number.isFinite(w.temperature);
  }

  loadWeather(): void {
    this.loading = true;
    this.weatherService.current(this.location ?? undefined).subscribe({
      next: (state) => {
        this.weather = state;
        this.loading = false;
      },
      error: () => {
        this.weather = null;
        this.loading = false;
      },
    });
  }

  retry(): void {
    this.loading = true;
    this.videoReady = false;
    this.weatherService.refresh().subscribe({
      next: (state) => {
        this.weather = state;
        this.loading = false;
      },
      error: () => {
        this.weather = null;
        this.loading = false;
      },
    });
  }
}
