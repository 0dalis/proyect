import { Injectable } from '@angular/core';
import Swal, { SweetAlertIcon } from 'sweetalert2';

export type DialogVariant = 'primary' | 'danger' | 'warning';

export interface ConfirmOptions {
  title: string;
  text?: string;
  confirmText?: string;
  cancelText?: string;
  variant?: DialogVariant;
  icon?: SweetAlertIcon;
}

export interface PromptOptions extends ConfirmOptions {
  inputLabel?: string;
  placeholder?: string;
  /** Si es obligatorio escribir algo para confirmar. */
  required?: boolean;
  /** 'date' pide una fecha (p. ej. la de baja); por defecto un texto largo. */
  inputType?: 'textarea' | 'date';
  /** Valor inicial y, para fechas, la máxima permitida (YYYY-MM-DD). */
  value?: string;
  max?: string;
}

/**
 * Ícono en cuadro redondeado de color (como los kpi-icon del panel) en lugar del
 * círculo con borde de SweetAlert. El color sale del tono; el glifo, del tipo de ícono.
 */
const ICON_TONES: Record<DialogVariant, string> = {
  primary: 'blue',
  danger: 'red',
  warning: 'amber',
};

const ICON_GLYPHS: Record<SweetAlertIcon, string> = {
  question: 'bi-question-lg',
  warning: 'bi-exclamation-triangle',
  error: 'bi-x-lg',
  info: 'bi-info-lg',
  success: 'bi-check-lg',
};

function iconOptions(variant: DialogVariant, icon: SweetAlertIcon | undefined) {
  if (!icon) {
    return {};
  }
  return {
    icon,
    iconHtml: `<i class="bi ${ICON_GLYPHS[icon]}" aria-hidden="true"></i>`,
    customIcon: `app-swal__icon app-swal__icon--${ICON_TONES[variant]}`,
  };
}

const CONFIRM_CLASSES: Record<DialogVariant, string> = {
  primary: 'btn btn-primary',
  danger: 'btn btn-danger',
  warning: 'btn btn-primary !border-amber-600 !bg-amber-600 hover:!bg-amber-700',
};

/** Si la acción termina antes, no se muestra nada (evita parpadeos). */
const SHOW_AFTER_MS = 250;
/** Ya visible, se queda al menos este tiempo para que se alcance a leer. */
const MIN_VISIBLE_MS = 500;
const PROCESSING_CLASS = 'app-swal--processing';

/**
 * Diálogos que piden una decisión (confirmar, escribir un motivo) con
 * SweetAlert2, y el aviso "Procesando…". Para avisos que no piden decisión
 * se usa ToastService.
 *
 *   if (await this.dialog.confirm({ title: '¿Eliminar?', variant: 'danger' })) { ... }
 *
 *   const done = this.dialog.processing();
 *   this.servicio.guardar(x).subscribe({ next: () => { done(); ... }, error: (e) => { done(); ... } });
 */
// Al pasar customClass en fire() SweetAlert reemplaza el del mixin: cada llamada repite estas
const BASE_CLASSES = {
  popup: 'app-swal',
  title: 'app-swal__title',
  htmlContainer: 'app-swal__text',
  actions: 'app-swal__actions',
  cancelButton: 'btn',
  input: 'app-swal__input',
  inputLabel: 'app-swal__label',
  validationMessage: 'app-swal__validation',
};

@Injectable({ providedIn: 'root' })
export class DialogService {
  private base = Swal.mixin({
    buttonsStyling: false,
    reverseButtons: true,
    focusCancel: true,
    customClass: BASE_CLASSES,
  });

  // Estado del "Procesando…": varias acciones a la vez comparten la misma alerta
  private pending = 0;
  private shownAt: number | null = null;
  private showTimer: ReturnType<typeof setTimeout> | null = null;
  private hideTimer: ReturnType<typeof setTimeout> | null = null;

  async confirm(options: ConfirmOptions): Promise<boolean> {
    const variant = options.variant ?? 'primary';
    const { customIcon, ...icon } = iconOptions(variant, options.icon ?? (variant === 'primary' ? 'question' : 'warning'));
    const result = await this.base.fire({
      title: options.title,
      text: options.text,
      ...icon,
      showCancelButton: true,
      confirmButtonText: options.confirmText ?? 'Confirmar',
      cancelButtonText: options.cancelText ?? 'Cancelar',
      customClass: { ...BASE_CLASSES, icon: customIcon, confirmButton: CONFIRM_CLASSES[variant] },
    });
    return result.isConfirmed;
  }

  /**
   * Confirmación con un campo de texto (por ejemplo, motivo de rechazo).
   * Devuelve null si se canceló.
   */
  async prompt(options: PromptOptions): Promise<string | null> {
    const variant = options.variant ?? 'primary';
    const { customIcon, ...icon } = iconOptions(variant, options.icon);
    const result = await this.base.fire({
      title: options.title,
      text: options.text,
      ...icon,
      input: options.inputType ?? 'textarea',
      inputLabel: options.inputLabel,
      inputPlaceholder: options.placeholder,
      inputValue: options.value ?? '',
      inputAttributes: options.max ? { max: options.max } : undefined,
      showCancelButton: true,
      confirmButtonText: options.confirmText ?? 'Confirmar',
      cancelButtonText: options.cancelText ?? 'Cancelar',
      customClass: { ...BASE_CLASSES, icon: customIcon, confirmButton: CONFIRM_CLASSES[variant] },
      inputValidator: (value: string) =>
        options.required && !value?.trim() ? (options.inputType === 'date' ? 'Elige una fecha.' : 'Escribe un motivo.') : null,
    });
    return result.isConfirmed ? String(result.value ?? '').trim() : null;
  }

  /**
   * Muestra "Procesando…" mientras una acción espera al servidor (guardar,
   * eliminar, descargar). Aparece tras 250 ms y, ya visible, dura al menos
   * 500 ms. Devuelve la función que lo cierra; llamarla dos veces no pasa nada.
   */
  processing(): () => void {
    this.begin();
    let finished = false;
    return () => {
      if (!finished) {
        finished = true;
        this.end();
      }
    };
  }

  private begin(): void {
    this.pending++;
    this.clearTimer('hide');
    if (this.pending === 1 && this.shownAt === null) {
      this.showTimer = setTimeout(() => this.showProcessing(), SHOW_AFTER_MS);
    }
  }

  private end(): void {
    this.pending = Math.max(0, this.pending - 1);
    if (this.pending > 0) {
      return;
    }
    this.clearTimer('show');
    if (this.shownAt !== null) {
      const wait = Math.max(0, MIN_VISIBLE_MS - (Date.now() - this.shownAt));
      this.hideTimer = setTimeout(() => this.hideProcessing(), wait);
    }
  }

  private showProcessing(): void {
    this.showTimer = null;
    // Si ya hay otro diálogo abierto (una confirmación), no se reemplaza
    if (Swal.isVisible()) {
      return;
    }
    this.shownAt = Date.now();
    void Swal.fire({
      title: 'Procesando…',
      text: 'Espera un momento, por favor.',
      allowOutsideClick: false,
      allowEscapeKey: false,
      showConfirmButton: false,
      customClass: {
        popup: `app-swal ${PROCESSING_CLASS}`,
        title: 'app-swal__title',
        htmlContainer: 'app-swal__text',
      },
      didOpen: () => Swal.showLoading(),
    });
  }

  private hideProcessing(): void {
    this.hideTimer = null;
    this.shownAt = null;
    // Solo cierra su propia alerta, nunca un diálogo que se abrió después
    if (Swal.getPopup()?.classList.contains(PROCESSING_CLASS)) {
      Swal.close();
    }
  }

  private clearTimer(timer: 'show' | 'hide'): void {
    const key = timer === 'show' ? 'showTimer' : 'hideTimer';
    if (this[key]) {
      clearTimeout(this[key]);
      this[key] = null;
    }
  }
}
