import { Component, Input } from '@angular/core';

/**
 * Icono "?" con un tooltip de ayuda. Se abre con hover, con foco de teclado y al tocarlo (el toque da foco).
 *   <app-help-tip text="Qué significa este campo"></app-help-tip>
 */
@Component({
  selector: 'app-help-tip',
  standalone: true,
  host: { class: 'group relative inline-flex align-middle' },
  template: `
    <button
      type="button"
      class="grid size-5 cursor-help place-items-center rounded-full text-neutral-400 hover:text-neutral-600 focus-visible:text-blue-600 focus-visible:outline-none dark:hover:text-neutral-300"
      [attr.aria-label]="'Ayuda: ' + text"
    >
      <i class="bi bi-question-circle text-[13px]" aria-hidden="true"></i>
    </button>
    <span
      role="tooltip"
      class="pointer-events-none absolute bottom-full left-1/2 z-30 mb-1.5 w-64 -translate-x-1/2 rounded-lg bg-neutral-900 px-3 py-2 text-xs leading-snug font-normal tracking-normal text-white normal-case opacity-0 shadow-lg transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 dark:bg-neutral-700"
    >
      {{ text }}
    </span>
  `,
})
export class HelpTipComponent {
  @Input() text = '';
}
