import { NgFor, NgIf } from '@angular/common';
import { Component } from '@angular/core';
import { Toast, TOAST_POSITIONS, ToastPosition, ToastService } from '../../../services/toast.service';

/**
 * Uso: <app-toast-container></app-toast-container> UNA sola vez, en app.component.html.
 * Pinta los toasts de ToastService en sus ocho posiciones. Sin inputs ni outputs.
 *
 * La más reciente queda arriba. Al entrar se deslizan desde el borde más
 * cercano; al salir regresan hacia ese borde y las demás suben suavemente.
 */
@Component({
  selector: 'app-toast-container',
  standalone: true,
  imports: [NgFor, NgIf],
  templateUrl: './toast-container.component.html',
  styleUrl: './toast-container.component.css',
})
export class ToastContainerComponent {
  positions = TOAST_POSITIONS;
  /** Toasts en modo icono que el usuario abrió para leer. */
  expanded = new Set<number>();

  constructor(public toastService: ToastService) {}

  /** El servicio las guarda de la más vieja a la más nueva: se invierte. */
  stack(position: ToastPosition): Toast[] {
    return this.toastService.byPosition(position).reverse();
  }

  trackById(_: number, toast: Toast): number {
    return toast.id;
  }

  /** En modo icono, tocarlo muestra el texto y pausa el tiempo. */
  toggle(toast: Toast): void {
    if (toast.display === 'full') {
      return;
    }
    if (this.expanded.has(toast.id)) {
      this.expanded.delete(toast.id);
      this.toastService.resume(toast.id);
    } else {
      this.expanded.add(toast.id);
      this.toastService.pause(toast.id);
    }
  }

  leave(toast: Toast): void {
    if (!this.expanded.has(toast.id)) {
      this.toastService.resume(toast.id);
    }
  }

  close(toast: Toast, event?: Event): void {
    event?.stopPropagation();
    this.expanded.delete(toast.id);
    this.toastService.dismiss(toast.id);
  }
}
