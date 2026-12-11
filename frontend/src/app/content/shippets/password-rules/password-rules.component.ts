import { NgFor } from '@angular/common';
import { Component, Input } from '@angular/core';
import { AbstractControl, ValidationErrors } from '@angular/forms';

/** Mismas reglas que Password::defaults() del backend (AppServiceProvider). */
const RULES: { label: string; ok: (v: string) => boolean }[] = [
  { label: 'Entre 8 y 64 caracteres', ok: (v) => [...v].length >= 8 && [...v].length <= 64 },
  { label: 'Una mayúscula', ok: (v) => /\p{Lu}/u.test(v) },
  { label: 'Una minúscula', ok: (v) => /\p{Ll}/u.test(v) },
  { label: 'Un número', ok: (v) => /\p{N}/u.test(v) },
  { label: 'Un símbolo, como ! @ # $ % & * ?', ok: (v) => /[\p{Z}\p{S}\p{P}]/u.test(v) },
];

export function strongPassword(control: AbstractControl): ValidationErrors | null {
  const value: string = control.value ?? '';
  return !value || RULES.every((rule) => rule.ok(value)) ? null : { weakPassword: true };
}

/**
 * Lista de requisitos que se marca mientras se escribe.
 *   <app-password-rules [value]="form.value.password" [confirmation]="form.value.password_confirmation"></app-password-rules>
 * Sin [confirmation] no muestra la fila "Las dos coinciden".
 */
@Component({
  selector: 'app-password-rules',
  standalone: true,
  imports: [NgFor],
  template: `
    <ul class="grid gap-1 text-xs" aria-live="polite">
      <li
        *ngFor="let rule of rules()"
        class="flex items-center gap-2"
        [class.text-green-700]="rule.ok"
        [class.dark:text-green-400]="rule.ok"
        [class.text-neutral-500]="!rule.ok"
      >
        <i class="bi" [class.bi-check-circle-fill]="rule.ok" [class.bi-circle]="!rule.ok" aria-hidden="true"></i>
        {{ rule.label }}
        <span class="sr-only">{{ rule.ok ? '(cumple)' : '(falta)' }}</span>
      </li>
    </ul>
  `,
})
export class PasswordRulesComponent {
  @Input() value: string | null = '';
  @Input() confirmation: string | null | undefined;

  rules(): { label: string; ok: boolean }[] {
    const value = this.value ?? '';
    const list = RULES.map((rule) => ({ label: rule.label, ok: rule.ok(value) }));
    if (this.confirmation !== undefined) list.push({ label: 'Las dos coinciden', ok: !!value && value === this.confirmation });
    return list;
  }
}
