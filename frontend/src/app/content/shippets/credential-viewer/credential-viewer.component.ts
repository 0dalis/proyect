import { Component, ElementRef, EventEmitter, Input, Output, ViewChild } from '@angular/core';
import { from, switchMap } from 'rxjs';
import { CredentialCompany, CredentialEmployee, CredentialOrientation } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { saveBlob } from '../../../utils/download';
import { errorMessage } from '../../../utils/error-message';
import { CredentialCardComponent } from '../credential-card/credential-card.component';
import { ModalComponent } from '../modal/modal.component';

const ORIENTATION_KEY = 'asist.credencial.orientacion';

/** Orientación recordada: la comparten el preview y la impresión masiva. */
export function readCredentialOrientation(): CredentialOrientation {
  try {
    return localStorage.getItem(ORIENTATION_KEY) === 'vertical' ? 'vertical' : 'horizontal';
  } catch {
    return 'horizontal';
  }
}

export function saveCredentialOrientation(value: CredentialOrientation): void {
  try {
    localStorage.setItem(ORIENTATION_KEY, value);
  } catch {
    // Sin almacenamiento se queda en la sesión actual
  }
}

function rotate180(source: HTMLCanvasElement): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = source.width;
  canvas.height = source.height;
  const ctx = canvas.getContext('2d');
  if (!ctx) {
    throw new Error('Canvas 2D no disponible');
  }
  ctx.rotate(Math.PI);
  ctx.drawImage(source, -source.width, -source.height);
  return canvas;
}

/**
 * Uso:
 *   <app-credential-viewer *ngIf="credencial" [employee]="credencial.employee" [company]="credencial.company"
 *     (closed)="credencial = null"></app-credential-viewer>
 *
 * Inputs: employee: CredentialEmployee (obligatorio), company: CredentialCompany (obligatorio).
 * Outputs: closed: void.
 * Modal con frente y reverso en la orientación elegida. "Descargar" captura las dos caras con html2canvas y el servidor arma el PDF
 * (POST employees/{public_id}/badge.pdf); sin captura usa GET del mismo PDF.
 */
@Component({
  selector: 'app-credential-viewer',
  standalone: true,
  imports: [ModalComponent, CredentialCardComponent],
  templateUrl: './credential-viewer.component.html',
  styleUrl: './credential-viewer.component.css',
})
export class CredentialViewerComponent {
  @Input() employee!: CredentialEmployee;
  @Input() company!: CredentialCompany;
  @Output() closed = new EventEmitter<void>();

  @ViewChild('frontCard') frontCard?: ElementRef<HTMLElement>;
  @ViewChild('backCard') backCard?: ElementRef<HTMLElement>;

  orientation: CredentialOrientation = readCredentialOrientation();
  busy = false;

  constructor(
    private empleadoService: EmpleadoService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  setOrientation(value: CredentialOrientation): void {
    this.orientation = value;
    saveCredentialOrientation(value);
  }

  download(): void {
    if (this.busy) {
      return;
    }
    const filename = `credencial-${this.employee.employee_code}.pdf`;
    const key = this.employee.public_id;
    this.busy = true;
    // La foto de las dos caras tarda: "Procesando…" desde antes de pedir el PDF
    const done = this.dialog.processing();

    from(this.capture())
      .pipe(
        switchMap((captures) =>
          captures
            ? this.empleadoService.renderBadge(key, captures, this.orientation)
            : // Sin canvas (o navegador no compatible): el PDF del servidor
              this.empleadoService.badge(key, this.orientation),
        ),
      )
      .subscribe({
        next: (blob) => {
          saveBlob(blob, filename);
          done();
          this.busy = false;
          this.toast.success('Lista para imprimir.', { title: 'Credencial descargada', icon: 'person-badge' });
        },
        error: (e) => {
          done();
          this.busy = false;
          this.toast.error(errorMessage(e));
        },
      });
  }

  /** Foto de las dos caras tal como se ven, para pegarlas en el PDF. */
  private async capture(): Promise<{ front: string; back: string } | null> {
    // Solo la tarjeta, sin el marco del preview
    const front = this.frontCard?.nativeElement.querySelector<HTMLElement>('.cred');
    const back = this.backCard?.nativeElement.querySelector<HTMLElement>('.cred');
    if (!front || !back) {
      return null;
    }
    // html2canvas mide la línea base del texto con un <img> de 1×1 en el body; el preflight
    // de Tailwind (img { display:block }) rompe esa medida y el texto sale corrido y cortado
    const fix = document.createElement('style');
    fix.textContent = 'body > div > img[src^="data:image/gif"] { display: inline; }';
    document.head.appendChild(fix);
    try {
      // Se carga solo al descargar, no en el bundle inicial
      const { default: html2canvas } = await import('html2canvas');
      const options = { backgroundColor: '#ffffff', scale: 3, logging: false };
      const backCanvas = await html2canvas(back, options);
      return {
        front: (await html2canvas(front, options)).toDataURL('image/png'),
        // En horizontal el reverso va de cabeza: al doblar por la línea central se lee derecho
        back: (this.orientation === 'horizontal' ? rotate180(backCanvas) : backCanvas).toDataURL('image/png'),
      };
    } catch {
      return null;
    } finally {
      fix.remove();
    }
  }
}
