import { Component, ElementRef, EventEmitter, Input, Output, ViewChild } from '@angular/core';
import { from, Observable, of, switchMap } from 'rxjs';
import { CredentialCompany, CredentialEmployee, CredentialOrientation } from '../../../models';
import { DialogService } from '../../../services/dialog.service';
import { EmpleadoService } from '../../../services/empleado.service';
import { ToastService } from '../../../services/toast.service';
import { openBlob, saveBlob } from '../../../utils/download';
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

/**
 * Uso:
 *   <app-credential-viewer *ngIf="credencial" [employee]="credencial.employee" [company]="credencial.company"
 *     (closed)="credencial = null"></app-credential-viewer>
 *
 * Inputs: employee: CredentialEmployee (obligatorio), company: CredentialCompany (obligatorio).
 * Outputs: closed: void.
 * Modal con frente y reverso en la orientación elegida. "Descargar" e "Imprimir"
 * capturan las dos caras con html2canvas y el servidor arma el PDF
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
    this.render('download');
  }

  print(): void {
    this.render('print');
  }

  private render(mode: 'download' | 'print'): void {
    if (this.busy) {
      return;
    }
    // Se abre antes de esperar al servidor para que el navegador no la bloquee
    const tab = mode === 'print' ? window.open('', '_blank') : null;
    const filename = `credencial-${this.employee.employee_code}.pdf`;
    const key = this.employee.public_id;
    this.busy = true;
    // La foto de las dos caras tarda: "Procesando…" desde antes de pedir el PDF
    const done = this.dialog.processing();

    from(this.capture())
      .pipe(
        switchMap((captures): Observable<Blob | null> =>
          captures
            ? this.empleadoService.renderBadge(key, captures, this.orientation)
            : // Sin canvas (o navegador no compatible): el PDF del servidor
              this.empleadoService.badge(key, this.orientation).pipe(
                switchMap((blob) => {
                  tab?.close();
                  saveBlob(blob, filename);
                  return of(null);
                }),
              ),
        ),
      )
      .subscribe({
        next: (blob) => {
          if (blob) {
            mode === 'print' ? openBlob(blob, tab, filename) : saveBlob(blob, filename);
          }
          done();
          this.busy = false;
          this.toast.success('Lista para imprimir.', {
            title: mode === 'print' ? 'Credencial enviada a impresión' : 'Credencial descargada',
            icon: 'person-badge',
          });
        },
        error: (e) => {
          done();
          this.busy = false;
          tab?.close();
          this.toast.error(errorMessage(e));
        },
      });
  }

  /** Foto de las dos caras tal como se ven, para pegarlas en el PDF. */
  private async capture(): Promise<{ front: string; back: string } | null> {
    const front = this.frontCard?.nativeElement;
    const back = this.backCard?.nativeElement;
    if (!front || !back) {
      return null;
    }
    try {
      // Se carga solo al imprimir, no en el bundle inicial
      const { default: html2canvas } = await import('html2canvas');
      const options = { backgroundColor: '#ffffff', scale: 3, logging: false };
      return {
        front: (await html2canvas(front, options)).toDataURL('image/png'),
        back: (await html2canvas(back, options)).toDataURL('image/png'),
      };
    } catch {
      return null;
    }
  }
}
