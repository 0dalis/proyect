import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, HostListener, OnDestroy, OnInit, ViewChild } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import jsQR from 'jsqr';
import { switchMap } from 'rxjs';
import { HelpTipComponent } from '../content/shippets/help-tip/help-tip.component';
import { WeatherHeroComponent } from '../content/shippets/weather-hero/weather-hero.component';
import { KioskInfo, PunchResult } from '../models';
import { KioskAttendance, KioskNews, KioskoTerminalService } from '../services/kiosko-terminal.service';
import { ThemeService } from '../services/theme.service';
import { WeatherPosition } from '../services/weather.service';
import { errorMessage } from '../utils/error-message';
import { STATUS_LABELS } from '../utils/labels';
import { TzDatePipe } from '../utils/tz-date.pipe';

const RESULT_SECONDS = 4;
/** La consulta de asistencia se cierra sola a los 30 segundos. */
const HISTORY_SECONDS = 30;
const SAME_QR_COOLDOWN_MS = 10_000;
/** Sin tocar nada este tiempo, se muestran los avisos de la empresa en carrusel. */
const IDLE_SECONDS = 60;
/** Cada aviso del carrusel se queda este tiempo. */
const SLIDE_SECONDS = 8;
/** Sin conexión al abrir: cada cuánto se reintenta validar el kiosko guardado. */
const RETRY_SECONDS = 10;

/**
 * Pantalla del kiosko de la entrada (tablet). Se activa con el código que da
 * el panel y se checa con el QR de la credencial o con número de empleado + PIN.
 * Usa el tema que le da el panel (Kioskos). Se desvincula revocándolo o eliminándolo desde el panel:
 * al recibir 401 vuelve a la pantalla de activación.
 */
@Component({
  selector: 'app-kiosko',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, ReactiveFormsModule, TzDatePipe, WeatherHeroComponent, HelpTipComponent],
  templateUrl: './kiosko.component.html',
  styleUrl: './kiosko.component.css',
})
export class KioskoComponent implements OnInit, OnDestroy {
  @ViewChild('video') video?: ElementRef<HTMLVideoElement>;

  labels = STATUS_LABELS;
  info: KioskInfo | null = null;
  now = new Date();
  news: KioskNews[] = [];
  cameraReady = false;
  cameraError: string | null = null;
  result: PunchResult | null = null;
  failure: string | null = null;
  busy = false;
  activationError: string | null = null;
  /** Había un kiosko guardado en este dispositivo: se valida antes de mostrar nada. */
  connecting: { name: string | null; retrying: boolean } | null = null;
  activationCode = new FormControl('', { nonNullable: true });

  // Teclado numérico: primero número de empleado, luego PIN
  keypadOpen = false;
  /** Checar, o solo consultar su asistencia (para quien no tiene la app). */
  keypadPurpose: 'punch' | 'history' = 'punch';
  keypadStep: 'number' | 'pin' = 'number';
  employeeNumber = '';
  pin = '';
  history: KioskAttendance | null = null;
  keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'borrar', '0', 'ok'];

  activationSteps = [
    'En el panel entra a <strong>Kioskos</strong> y toca <strong>Nuevo kiosko</strong>.',
    'Copia el <strong>código de activación</strong> que aparece.',
    'Pégalo aquí y toca <strong>Activar kiosko</strong>. Permite el uso de la cámara para leer las credenciales.',
  ];

  /** Carrusel de avisos cuando nadie usa el kiosko. */
  showcase = false;
  /** Salida antes de tiempo (más allá de la tolerancia del turno): se pide confirmar. */
  earlyLeave: { payload: Record<string, string | boolean>; message: string } | null = null;
  slide = 0;
  online = navigator.onLine;
  resultSeconds = RESULT_SECONDS;
  historySeconds = HISTORY_SECONDS;
  /** Clima de la oficina (si tiene ubicación); sin ella, encabezado simple. */
  weatherAt: WeatherPosition | null = null;
  private lastActivity = Date.now();
  private slideTick = 0;
  private audio?: AudioContext;

  private canvas = document.createElement('canvas');
  private token: string | null = null;
  private stream?: MediaStream;
  private timers: ReturnType<typeof setInterval>[] = [];
  private resultTimer?: ReturnType<typeof setTimeout>;
  private retryTimer?: ReturnType<typeof setTimeout>;
  private lastQr = { value: '', at: 0 };

  constructor(
    private terminal: KioskoTerminalService,
    private theme: ThemeService,
  ) {}

  /** Cualquier toque o tecla cuenta como actividad (reinicia la espera del carrusel). */
  @HostListener('document:pointerdown')
  @HostListener('document:keydown')
  onActivity(): void {
    this.lastActivity = Date.now();
  }

  /** Teclado físico o numérico USB sobre el teclado en pantalla: números, borrar, Enter y Esc. */
  @HostListener('document:keydown', ['$event'])
  onKey(event: KeyboardEvent): void {
    if (!this.keypadOpen || this.busy || event.ctrlKey || event.altKey || event.metaKey) {
      return;
    }
    if (event.key === 'Escape') {
      event.preventDefault();
      this.closeKeypad();
      return;
    }
    const key = /^[0-9]$/.test(event.key)
      ? event.key
      : event.key === 'Backspace'
        ? 'borrar'
        : event.key === 'Enter'
          ? 'ok'
          : null;
    if (key) {
      // Enter no debe "presionar" además el botón que tenga el foco
      event.preventDefault();
      this.pressKey(key);
    }
  }

  @HostListener('window:online')
  @HostListener('window:offline')
  onConnection(): void {
    this.online = navigator.onLine;
  }

  ngOnInit(): void {
    this.timers.push(setInterval(() => this.tick(), 1000));
    this.token = this.terminal.storedToken();
    if (this.token) {
      this.connecting = { name: this.terminal.storedName(), retrying: false };
      this.connect();
    }
  }

  ngOnDestroy(): void {
    this.timers.forEach(clearInterval);
    clearTimeout(this.resultTimer);
    clearTimeout(this.retryTimer);
    this.stream?.getTracks().forEach((track) => track.stop());
  }

  activate(): void {
    this.token = this.activationCode.value.trim();
    this.activationError = null;
    this.connect(true);
  }

  /** Reloj, y tras IDLE_SECONDS sin actividad el carrusel de avisos (que avanza solo). */
  private tick(): void {
    this.now = new Date();
    if (this.earlyLeave && Date.now() - this.lastActivity > 15_000) {
      this.confirmEarlyLeave(false);
    }
    const busyScreen = this.keypadOpen || !!this.result || !!this.history || !!this.earlyLeave || this.busy;
    if (!this.showcase && this.news.length && !busyScreen && Date.now() - this.lastActivity > IDLE_SECONDS * 1000) {
      this.openShowcase();
    } else if (this.showcase && ++this.slideTick >= SLIDE_SECONDS) {
      this.nextSlide();
    }
  }

  openShowcase(): void {
    this.slide = 0;
    this.slideTick = 0;
    this.showcase = true;
  }

  closeShowcase(): void {
    this.showcase = false;
    this.lastActivity = Date.now();
  }

  goToSlide(index: number): void {
    this.slide = index;
    this.slideTick = 0;
  }

  nextSlide(): void {
    this.goToSlide((this.slide + 1) % Math.max(1, this.news.length));
  }

  /** Eliminado o desactivado desde el panel: olvida el token y su tema y vuelve a pedir activación. */
  private revoked(): void {
    this.terminal.forgetToken();
    this.theme.setMode('light');
    this.stream?.getTracks().forEach((track) => track.stop());
    this.info = null;
    this.connecting = null;
    this.showcase = false;
    this.activationError =
      'Este kiosko ya no está activo: se eliminó o se desactivó desde el panel. Pide a un administrador que genere un código nuevo.';
  }

  private isRevoked(e: unknown): boolean {
    return e instanceof HttpErrorResponse && e.status === 401;
  }

  /**
   * Pide el CSRF, valida el token con /kiosk/me y enciende noticias y cámara.
   * `typed`: el código se acaba de escribir; si no, es el guardado en este dispositivo.
   */
  private connect(typed = false): void {
    const token = this.token!;
    this.terminal
      .prepare()
      .pipe(switchMap(() => this.terminal.me(token)))
      .subscribe({
        next: (info) => {
          this.connecting = null;
          this.info = info;
          this.theme.setMode(info.kiosk.theme ?? 'light');
          const { latitude, longitude, name } = info.office;
          this.weatherAt = latitude != null && longitude != null ? { lat: latitude, lon: longitude, place: name, source: 'office' } : null;
          // También al reconectar: por si le cambiaron el nombre en el panel
          this.terminal.saveToken(token, info.kiosk.name);
          this.loadNews();
          // Cada 5 min: avisos nuevos y el tema, por si lo cambiaron en el panel
          this.timers.push(setInterval(() => this.refresh(), 5 * 60_000));
          // Espera a que la vista del kiosko exista antes de encender la cámara
          setTimeout(() => this.startCamera());
        },
        error: (e) => {
          this.info = null;
          if (!typed && this.isRevoked(e)) {
            this.revoked();
          } else if (!typed) {
            // Sin conexión o servidor caído: el kiosko sigue siendo válido, se reintenta solo
            this.connecting = { name: this.terminal.storedName(), retrying: true };
            this.retryTimer = setTimeout(() => this.connect(), RETRY_SECONDS * 1000);
          } else {
            this.activationError = this.isRevoked(e) ? 'Código de activación no válido.' : errorMessage(e);
          }
        },
      });
  }

  private refresh(): void {
    this.loadNews();
    this.terminal.me(this.token!).subscribe({
      next: (info) => this.theme.setMode(info.kiosk.theme ?? 'light'),
      error: (e) => this.isRevoked(e) && this.revoked(),
    });
  }

  loadNews(): void {
    this.terminal.news(this.token!).subscribe({
      next: (news) => (this.news = news),
      // Las noticias no son críticas para checar; un 401 sí: el kiosko fue revocado
      error: (e) => this.isRevoked(e) && this.revoked(),
    });
  }

  private startCamera(): void {
    const video = this.video?.nativeElement;
    if (!video || !navigator.mediaDevices?.getUserMedia) {
      this.cameraError = 'Este dispositivo no tiene cámara disponible. Usa el teclado.';
      return;
    }
    navigator.mediaDevices
      .getUserMedia({ video: { facingMode: 'user', width: 640, height: 480 } })
      .then((stream) => {
        this.stream = stream;
        video.srcObject = stream;
        return video.play();
      })
      .then(() => {
        this.cameraReady = true;
        this.timers.push(setInterval(() => this.scan(), 300));
      })
      .catch(() => (this.cameraError = 'No se dio permiso para usar la cámara. Usa el teclado.'));
  }

  private scan(): void {
    const video = this.video?.nativeElement;
    if (!video || this.busy || this.result || this.history || this.keypadOpen || this.earlyLeave || video.readyState < 2) {
      return;
    }
    const frame = this.grabFrame(video, 480);
    const code = jsQR(frame.data, frame.width, frame.height, { inversionAttempts: 'dontInvert' });
    if (!code?.data) {
      return;
    }
    // El mismo QR frente a la cámara no vuelve a checar en 10 s
    if (code.data === this.lastQr.value && Date.now() - this.lastQr.at < SAME_QR_COOLDOWN_MS) {
      return;
    }
    this.lastQr = { value: code.data, at: Date.now() };
    this.punch({ method: 'qr', qr: code.data });
  }

  private grabFrame(video: HTMLVideoElement, width: number): ImageData {
    const height = Math.round((video.videoHeight / video.videoWidth) * width) || 360;
    this.canvas.width = width;
    this.canvas.height = height;
    const context = this.canvas.getContext('2d', { willReadFrequently: true })!;
    context.drawImage(video, 0, 0, width, height);
    return context.getImageData(0, 0, width, height);
  }

  pressKey(key: string): void {
    const isNumber = this.keypadStep === 'number';
    const value = isNumber ? this.employeeNumber : this.pin;
    if (key === 'ok') {
      this.confirmKeypad();
      return;
    }
    let next = value;
    if (key === 'borrar') {
      next = value.slice(0, -1);
    } else if (value.length < (isNumber ? 10 : 6)) {
      next = value + key;
    }
    if (isNumber) {
      this.employeeNumber = next;
    } else {
      this.pin = next;
    }
  }

  private confirmKeypad(): void {
    if (this.keypadStep === 'number' && this.employeeNumber) {
      this.keypadStep = 'pin';
    } else if (this.keypadStep === 'pin' && this.pin.length === 6) {
      const payload = { method: 'pin', employee_number: this.employeeNumber, pin: this.pin };
      if (this.keypadPurpose === 'history') {
        this.showHistory(payload);
      } else {
        this.punch(payload);
      }
    }
  }

  openKeypad(purpose: 'punch' | 'history' = 'punch'): void {
    this.keypadPurpose = purpose;
    this.employeeNumber = '';
    this.pin = '';
    this.keypadStep = 'number';
    this.keypadOpen = true;
  }

  closeKeypad(): void {
    this.keypadOpen = false;
  }

  private punch(payload: Record<string, string | boolean>): void {
    this.busy = true;
    this.failure = null;
    this.terminal.punch(this.token!, payload).subscribe({
      next: (result) => {
        this.busy = false;
        this.keypadOpen = false;
        this.showcase = false;
        this.showResult(result);
      },
      error: (e) => {
        this.busy = false;
        if (this.isRevoked(e)) {
          this.revoked();
          return;
        }
        const early = e instanceof HttpErrorResponse ? e.error?.errors?.early_leave?.[0] : null;
        if (early) {
          this.keypadOpen = false;
          this.earlyLeave = { payload, message: early };
          return;
        }
        this.beep('bad');
        this.failure = errorMessage(e);
        this.pin = '';
        this.resultTimer = setTimeout(() => (this.failure = null), RESULT_SECONDS * 1000);
      },
    });
  }

  private showHistory(payload: Record<string, string>): void {
    this.busy = true;
    this.failure = null;
    this.terminal.myAttendance(this.token!, payload).subscribe({
      next: (history) => {
        this.busy = false;
        this.history = history;
        this.keypadOpen = false;
        clearTimeout(this.resultTimer);
        // Se cierra solo para que el siguiente no vea la asistencia de otro
        this.resultTimer = setTimeout(() => (this.history = null), HISTORY_SECONDS * 1000);
      },
      error: (e) => {
        this.busy = false;
        if (this.isRevoked(e)) {
          this.revoked();
          return;
        }
        this.failure = errorMessage(e);
        this.pin = '';
      },
    });
  }

  /** Sí registra la salida anticipada (o la descarta: un QR pasado por error). */
  confirmEarlyLeave(confirm: boolean): void {
    const pending = this.earlyLeave;
    this.earlyLeave = null;
    this.lastActivity = Date.now();
    if (confirm && pending) {
      this.punch({ ...pending.payload, confirm_early_leave: true });
    }
  }

  closeHistory(): void {
    clearTimeout(this.resultTimer);
    this.history = null;
  }

  private showResult(result: PunchResult): void {
    this.result = result;
    this.beep(this.tone(result));
    clearTimeout(this.resultTimer);
    this.resultTimer = setTimeout(() => (this.result = null), RESULT_SECONDS * 1000);
  }

  initials(name: string): string {
    return name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((w) => w[0].toUpperCase())
      .join('');
  }

  /** Cuántos días de la consulta hay de cada tipo (para sus 3 cifras). */
  historyCount(h: KioskAttendance, status: 'on_time' | 'late' | 'absent'): number {
    return h.days.filter((d) => d.status === status).length;
  }

  /**
   * Sonido corto para quien no está mirando la pantalla: dos tonos altos (bien),
   * uno medio (retardo) o uno grave (error). Sin archivos: Web Audio.
   */
  private beep(tone: 'good' | 'bad' | 'warn'): void {
    try {
      this.audio ??= new AudioContext();
      const notes = { good: [880, 1320], warn: [660], bad: [220] }[tone];
      notes.forEach((frequency, i) => {
        const osc = this.audio!.createOscillator();
        const gain = this.audio!.createGain();
        const start = this.audio!.currentTime + i * 0.16;
        osc.frequency.value = frequency;
        gain.gain.setValueAtTime(0.18, start);
        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.15);
        osc.connect(gain).connect(this.audio!.destination);
        osc.start(start);
        osc.stop(start + 0.16);
      });
    } catch {
      /* sin audio: no pasa nada */
    }
  }

  /** Verde: a tiempo o diferida; rojo: falta; ámbar: lo demás. */
  tone(r: PunchResult): 'good' | 'bad' | 'warn' {
    return r.deferred || r.status === 'on_time' ? 'good' : r.status === 'absent' ? 'bad' : 'warn';
  }
}
