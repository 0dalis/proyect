import { NgIf, NgTemplateOutlet } from '@angular/common';
import { Component, Input } from '@angular/core';
import { CredentialCompany, CredentialEmployee, CredentialOrientation } from '../../../models';
import { initialsOf } from '../image-upload/image-upload.component';

/**
 * Uso:
 *   <app-credential-card [employee]="empleado" [company]="empresa" orientation="horizontal" face="front"></app-credential-card>
 *
 * Inputs: employee: CredentialEmployee (obligatorio), company: CredentialCompany (obligatorio),
 *         orientation: 'horizontal' | 'vertical' ('horizontal'), face: 'front' | 'back' ('front').
 * Una cara de la credencial al tamaño real de una tarjeta CR80 (85.6 × 53.98 mm).
 * El visor la captura con html2canvas para el PDF en hoja Carta.
 */
@Component({
  selector: 'app-credential-card',
  standalone: true,
  imports: [NgIf, NgTemplateOutlet],
  templateUrl: './credential-card.component.html',
  styleUrl: './credential-card.component.css',
})
export class CredentialCardComponent {
  @Input() employee!: CredentialEmployee;
  @Input() company!: CredentialCompany;
  @Input() orientation: CredentialOrientation = 'horizontal';
  @Input() face: 'front' | 'back' = 'front';

  get initials(): string {
    return initialsOf(`${this.employee.first_name} ${this.employee.last_name}`);
  }

  get where(): string {
    return [this.employee.area?.name, this.employee.office?.name].filter(Boolean).join(' · ');
  }

  get temporary(): boolean {
    return this.employee.employment_type === 'temporary';
  }

  get expires(): string {
    return this.format(this.employee.badge_expires_on);
  }

  get issued(): string {
    return this.format(this.employee.badge_issued_at);
  }

  get dates(): string {
    const issued = this.issued;
    return [issued && `Emitida ${issued}`, this.expires && `Vigencia ${this.expires}`].filter(Boolean).join(' · ');
  }

  /** dd/mm/yyyy; las fechas sin hora se leen tal cual para no correr un día. */
  private format(value: string | null | undefined): string {
    if (!value) {
      return '';
    }
    const [year, month, day] = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)?.slice(1) ?? [];
    if (year) {
      return `${day}/${month}/${year}`;
    }
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
      return '';
    }
    const pad = (part: number) => String(part).padStart(2, '0');
    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
  }
}
