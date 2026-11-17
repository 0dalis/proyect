import { NgClass } from '@angular/common';
import { Component, EventEmitter, HostListener, Input, Output } from '@angular/core';

/**
 * Uso:
 *   <app-modal *ngIf="isXModalOpen" heading="Nuevo turno" size="lg" (closed)="closeXModal()">
 *     ...formulario...
 *     <div modal-footer>
 *       <button class="btn" (click)="closeXModal()">Cancelar</button>
 *       <button class="btn btn-primary" (click)="saveX()">Guardar</button>
 *     </div>
 *   </app-modal>
 *
 * Inputs: heading (título), size: 'md' | 'lg' | 'xl' (por omisión 'md').
 * Outputs: closed → al tocar la X, el fondo o presionar Escape.
 */
@Component({
  selector: 'app-modal',
  standalone: true,
  imports: [NgClass],
  templateUrl: './modal.component.html',
  styleUrl: './modal.component.css',
})
export class ModalComponent {
  @Input() heading = '';
  @Input() size: 'md' | 'lg' | 'xl' = 'md';
  @Output() closed = new EventEmitter<void>();

  @HostListener('document:keydown.escape')
  close(): void {
    this.closed.emit();
  }
}
