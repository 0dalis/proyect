import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, OnDestroy, OnInit, ViewChild } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import jsQR from 'jsqr';
import { switchMap } from 'rxjs';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { KioskInfo, PunchResult } from '../models';
import { DialogService } from '../services/dialog.service';
import { KioskAttendance, KioskNews, KioskoTerminalService } from '../services/kiosko-terminal.service';
import { errorMessage } from '../utils/error-message';
import { STATUS_LABELS } from '../utils/labels';
import { TzDatePipe } from '../utils/tz-date.pipe';

const RESULT_SECONDS = 4;
/** La consulta de asistencia se cierra sola a los 30 segundos. */
const HISTORY_SECONDS = 30;
const SAME_QR_COOLDOWN_MS = 10_000;

/**
 * Pantalla del kiosko de la entrada (tablet). Se activa con el código que da
 * el panel y se checa con el QR de la credencial o con número de empleado + PIN.
 */
@Component({
  selector: 'app-kiosko',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, ReactiveFormsModule, ThemeToggleComponent, TzDatePipe],
  templateUrl: './kiosko.component.html',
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

  private canvas = document.createElement('canvas');
  private token: string | null = null;
  private stream?: MediaStream;
  private timers: ReturnType<typeof setInterval>[] = [];
  private resultTimer?: ReturnType<typeof setTimeout>;
  private lastQr = { value: '', at: 0 };

  constructor(
    private terminal: KioskoTerminalService,
    private dialog: DialogService,
  ) {}

  ngOnInit(): void {
    this.timers.push(setInterval(() => (this.now = new Date()), 1000));
    this.token = this.terminal.storedToken();
    if (this.token) {
      this.connect();
    }
  }

  ngOnDestroy(): void {
    this.timers.forEach(clearInterval);
    clearTimeout(this.resultTimer);
    this.stream?.getTracks().forEach((track) => track.stop());
  }

  activate(): void {
    this.token = this.activationCode.value.trim();
    this.activationError = null;
    this.connect(true);
  }

  async deactivate(): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: '¿Desvincular este kiosko?',
      text: 'Necesitarás un código de activación nuevo del panel para volver a usarlo.',
      confirmText: 'Desvincular',
      variant: 'danger',
    });
    if (confirmed) {
      this.terminal.forgetToken();
      location.reload();
    }
  }

  /** Pide el CSRF, valida el token con /kiosk/me y enciende noticias y cámara. */
  private connect(saveToken = false): void {
    const token = this.token!;
    this.terminal
      .prepare()
      .pipe(switchMap(() => this.terminal.me(token)))
      .subscribe({
        next: (info) => {
          this.info = info;
          if (saveToken) {
            this.terminal.saveToken(token);
          }
          this.loadNews();
          this.timers.push(setInterval(() => this.loadNews(), 5 * 60_000));
          // Espera a que la vista del kiosko exista antes de encender la cámara
          setTimeout(() => this.startCamera());
        },
        error: (e) => {
          this.info = null;
          this.activationError =
            e instanceof HttpErrorResponse && e.status === 401 ? 'Código de activación no válido.' : errorMessage(e);
        },
      });
  }

  loadNews(): void {
    this.terminal.news(this.token!).subscribe({
      next: (news) => (this.news = news),
      error: () => undefined, // Las noticias no son críticas para checar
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
    if (!video || this.busy || this.result || this.history || this.keypadOpen || video.readyState < 2) {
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

  /** Foto de evidencia de quién checó (JPEG en data URL). */
  private photo(): string | null {
    const video = this.video?.nativeElement;
    if (!this.cameraReady || !video) {
      return null;
    }
    this.grabFrame(video, 320);
    return this.canvas.toDataURL('image/jpeg', 0.7);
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

  private punch(payload: Record<string, string>): void {
    this.busy = true;
    this.failure = null;
    this.terminal.punch(this.token!, { ...payload, photo: this.photo() }).subscribe({
      next: (result) => {
        this.busy = false;
        this.keypadOpen = false;
        this.showResult(result);
      },
      error: (e) => {
        this.busy = false;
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
        this.failure = errorMessage(e);
        this.pin = '';
      },
    });
  }

  closeHistory(): void {
    clearTimeout(this.resultTimer);
    this.history = null;
  }

  private showResult(result: PunchResult): void {
    this.result = result;
    clearTimeout(this.resultTimer);
    this.resultTimer = setTimeout(() => (this.result = null), RESULT_SECONDS * 1000);
  }

  /** Verde: a tiempo o diferida; rojo: falta; ámbar: lo demás. */
  tone(r: PunchResult): 'good' | 'bad' | 'warn' {
    return r.deferred || r.status === 'on_time' ? 'good' : r.status === 'absent' ? 'bad' : 'warn';
  }
}
