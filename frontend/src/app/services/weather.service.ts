import { HttpClient } from '@angular/common/http';
import { Injectable } from '@angular/core';
import { catchError, map, Observable, of, switchMap, tap, timeout } from 'rxjs';
import { AuthService } from './auth.service';

/** Condición agrupada a partir del weather_code WMO de Open-Meteo. */
export type WeatherKind = 'clear-day' | 'clear-night' | 'cloudy' | 'fog' | 'rain' | 'storm' | 'snow';

export interface WeatherState {
  kind: WeatherKind;
  /** Etiqueta en español para mostrar (Despejado, Lluvia, ...). */
  label: string;
  temperature: number;
  /** "tu ubicación", nombre de la oficina o la ciudad de respaldo. */
  place: string;
  /** De dónde salió la ubicación (para ofrecer "usar mi ubicación"). */
  source: 'device' | 'office' | 'fallback';
  isDay: boolean;
  /** Imagen fija del fondo (public/weather/*.jpg): póster y modo sin movimiento. */
  background: string;
  /** Video en bucle del fondo (public/weather/*.webm). */
  video: string;
}

interface OpenMeteoResponse {
  current: { temperature_2m: number; weather_code: number; is_day: number };
}

export interface WeatherPosition {
  lat: number;
  lon: number;
  place: string;
  source: 'device' | 'office' | 'fallback';
}

const CACHE_KEY = 'ac-weather-cache-v3';
/** Si el aviso de ubicación sigue sin respuesta, se usa la oficina. */
const GEO_WAIT_MS = 6000;
const CACHE_MS = 30 * 60 * 1000;
/** Sin geolocalización ni oficina con coordenadas: CDMX como último recurso. */
const FALLBACK: WeatherPosition = { lat: 19.4326, lon: -99.1332, place: 'Ciudad de México', source: 'fallback' };

/** weather_code WMO → condición agrupada (https://open-meteo.com/en/docs). */
export function mapWeatherCode(code: number, isDay: boolean): { kind: WeatherKind; label: string } {
  if (code === 0 || code === 1) {
    return isDay ? { kind: 'clear-day', label: 'Despejado' } : { kind: 'clear-night', label: 'Noche despejada' };
  }
  if (code === 2) return { kind: 'cloudy', label: 'Medio nublado' };
  if (code === 3) return { kind: 'cloudy', label: 'Nublado' };
  if (code === 45 || code === 48) return { kind: 'fog', label: 'Niebla' };
  if ((code >= 51 && code <= 67) || (code >= 80 && code <= 82)) return { kind: 'rain', label: 'Lluvia' };
  if (code >= 95) return { kind: 'storm', label: 'Tormenta' };
  if ((code >= 71 && code <= 77) || code === 85 || code === 86) return { kind: 'snow', label: 'Nieve' };
  return { kind: 'cloudy', label: 'Nublado' };
}

export function backgroundFor(kind: WeatherKind): string {
  return `/weather/${kind}.jpg`;
}

export function videoFor(kind: WeatherKind): string {
  return `/weather/${kind}.webm`;
}

/**
 * Clima de la ubicación aproximada del usuario (estilo app Clima de iOS).
 * Usa Open-Meteo (gratis, sin API key), la geolocalización del navegador y la
 * oficina como respaldo.
 */
@Injectable({ providedIn: 'root' })
export class WeatherService {
  private memory: { at: number; key: string; value: WeatherState } | null = null;

  constructor(
    private http: HttpClient,
    private auth: AuthService,
  ) {}

  /** at: ubicación fija (el kiosko usa la de su oficina; ahí no hay usuario con sesión). */
  current(at?: WeatherPosition): Observable<WeatherState> {
    return (at ? of(at) : this.position()).pipe(
      switchMap((pos) => {
        const key = `${pos.lat.toFixed(2)},${pos.lon.toFixed(2)}`;
        const cached = this.readCache(key);
        if (cached) {
          return of(cached);
        }
        const url =
          `https://api.open-meteo.com/v1/forecast?latitude=${pos.lat.toFixed(4)}` +
          `&longitude=${pos.lon.toFixed(4)}&current=temperature_2m,weather_code,is_day&timezone=auto`;
        return this.http.get<OpenMeteoResponse>(url).pipe(
          map((res) => {
            const isDay = (res.current?.is_day ?? 1) === 1;
            const { kind, label } = mapWeatherCode(res.current?.weather_code ?? 3, isDay);
            const state: WeatherState = {
              kind,
              label,
              temperature: Math.round(res.current?.temperature_2m ?? 0),
              place: pos.place,
              source: pos.source,
              isDay,
              background: backgroundFor(kind),
              video: videoFor(kind),
            };
            return state;
          }),
          tap((state) => this.writeCache(key, state)),
          // Sin internet o API caída: estado neutro, no rompe la vista
          catchError(() =>
            of<WeatherState>({
              kind: 'cloudy',
              label: 'Nublado',
              temperature: NaN,
              place: pos.place,
              source: pos.source,
              isDay: true,
              background: backgroundFor('cloudy'),
              video: videoFor('cloudy'),
            }),
          ),
        );
      }),
    );
  }

  /** Botón "usar mi ubicación": olvida la posición y vuelve a pedir permiso. */
  refresh(): Observable<WeatherState> {
    this.memory = null;
    try {
      localStorage.removeItem(CACHE_KEY);
    } catch {
      /* almacenamiento no disponible */
    }
    return this.current();
  }

  /**
   * Empleado: siempre el clima de su oficina (la suya o la primera de la
   * empresa con coordenadas); nunca se le pide ubicación.
   * Dueño/admin/gerente: geolocalización; si la niega, la ignora o la quitó
   * después, la oficina; si no hay oficina con coordenadas, CDMX.
   */
  private position(): Observable<WeatherPosition> {
    const user = this.auth.user;
    const loc = user?.weather_location;
    const office: WeatherPosition | null = loc
      ? { lat: loc.latitude, lon: loc.longitude, place: loc.place, source: 'office' }
      : null;

    if (user?.role === 'employee') return of(office ?? FALLBACK);

    // Sin guardar la posición: así, si el usuario quita el permiso, se respeta
    // al momento (con permiso, maximumAge hace que la respuesta sea inmediata)
    return this.geolocate().pipe(
      timeout({ first: GEO_WAIT_MS, with: () => of(null) }),
      map((geo) => geo ?? office ?? FALLBACK),
    );
  }

  private geolocate(): Observable<WeatherPosition | null> {
    return new Observable<WeatherPosition | null>((subscriber) => {
      const done = (value: WeatherPosition | null) => {
        subscriber.next(value);
        subscriber.complete();
      };
      if (!('geolocation' in navigator)) {
        done(null);
        return;
      }
      try {
        navigator.geolocation.getCurrentPosition(
          // Precisión reducida a ~1 km (ubicación aproximada, como iOS)
          (p) =>
            done({
              lat: Math.round(p.coords.latitude * 100) / 100,
              lon: Math.round(p.coords.longitude * 100) / 100,
              place: 'tu ubicación',
              source: 'device',
            }),
          () => done(null),
          { timeout: 8000, maximumAge: 30 * 60 * 1000 },
        );
      } catch {
        done(null);
      }
    });
  }

  private readCache(key: string): WeatherState | null {
    if (this.memory?.key === key && Date.now() - this.memory.at < CACHE_MS) return this.memory.value;
    try {
      const raw = localStorage.getItem(CACHE_KEY);
      if (!raw) return null;
      const parsed = JSON.parse(raw) as { at: number; key: string; value: WeatherState };
      if (parsed.key === key && Date.now() - parsed.at < CACHE_MS) {
        this.memory = parsed;
        return parsed.value;
      }
    } catch {
      /* caché corrupta */
    }
    return null;
  }

  private writeCache(key: string, value: WeatherState): void {
    this.memory = { at: Date.now(), key, value };
    try {
      localStorage.setItem(CACHE_KEY, JSON.stringify(this.memory));
    } catch {
      /* sin storage */
    }
  }
}
