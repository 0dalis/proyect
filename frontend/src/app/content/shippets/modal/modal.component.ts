import { NgClass, NgIf } from '@angular/common';
import { AfterViewInit, Component, ElementRef, EventEmitter, HostListener, Input, OnDestroy, Output, ViewChild } from '@angular/core';

/** Modales abiertos a la vez (uno encima de otro): el scroll de la página se libera al cerrar el último. */
let openModals = 0;

/**
 * Uso:
 *   <app-modal *ngIf="isXModalOpen" heading="Nuevo turno" icon="clock" subtitle="Horario y tolerancias" size="lg" (closed)="closeXModal()">
 *     ...formulario...
 *     <div modal-footer>
 *       <button class="btn" (click)="closeXModal()">Cancelar</button>
 *       <button class="btn btn-primary" (click)="saveX()">Guardar</button>
 *     </div>
 *   </app-modal>
 *
 * Inputs: heading (título), subtitle e icon (Bootstrap Icons sin "bi-") opcionales,
 * size: 'md' | 'lg' | 'xl' (por omisión 'md').
 * Outputs: closed → al tocar la X, el fondo o presionar Escape.
 *
 * Encabezado y pie quedan fijos y solo el contenido se desplaza: los botones de
 * guardar siempre están a la vista. En el celular se abre como hoja desde abajo.
 * Para separar un formulario largo en secciones: <h3 class="modal-section">Trabajo</h3>.
 */
@Component({
  selector: 'app-modal',
  standalone: true,
  imports: [NgClass, NgIf],
  templateUrl: './modal.component.html',
  styleUrl: './modal.component.css',
})
export class ModalComponent implements AfterViewInit, OnDestroy {
  @Input() heading = '';
  @Input() subtitle = '';
  @Input() icon = '';
  /** Color del ícono: danger para acciones destructivas (eliminar). */
  @Input() tone: 'primary' | 'danger' = 'primary';
  @Input() size: 'md' | 'lg' | 'xl' = 'md';
  @Output() closed = new EventEmitter<void>();

  @ViewChild('dialog') private dialog?: ElementRef<HTMLElement>;
  private previousFocus: Element | null = null;

  ngAfterViewInit(): void {
    this.previousFocus = document.activeElement;
    if (openModals++ === 0) {
      document.documentElement.style.overflow = 'hidden';
    }
    // El foco entra al modal (al primer campo si lo hay) para el teclado y lectores de pantalla
    const dialog = this.dialog?.nativeElement;
    const first = dialog?.querySelector<HTMLElement>('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
    (first ?? dialog)?.focus({ preventScroll: true });
  }

  ngOnDestroy(): void {
    if (--openModals === 0) {
      document.documentElement.style.overflow = '';
    }
    (this.previousFocus as HTMLElement | null)?.focus?.({ preventScroll: true });
  }

  @HostListener('document:keydown.escape')
  close(): void {
    this.closed.emit();
  }

  /** Tab no se sale del modal: al llegar al último elemento vuelve al primero. */
  trapFocus(event: KeyboardEvent): void {
    if (event.key !== 'Tab' || !this.dialog) {
      return;
    }
    const focusable = [
      ...this.dialog.nativeElement.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ].filter((el) => el.offsetParent !== null);
    if (!focusable.length) {
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      last.focus();
      event.preventDefault();
    } else if (!event.shiftKey && document.activeElement === last) {
      first.focus();
      event.preventDefault();
    }
  }
}
