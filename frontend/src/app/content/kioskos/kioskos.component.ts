import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { Kiosk, KioskTheme, Office } from '../../models';
import { DialogService } from '../../services/dialog.service';
import { KioskoService } from '../../services/kiosko.service';
import { OrganizacionService } from '../../services/organizacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { HelpTipComponent } from '../shippets/help-tip/help-tip.component';
import { ModalComponent } from '../shippets/modal/modal.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

/** Kioskos: tabletas o PCs en la entrada para checar con credencial QR o PIN. */
@Component({
  selector: 'app-kioskos',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, ReactiveFormsModule, HelpTipComponent, ModalComponent, PageHeaderComponent, SkeletonComponent],
  templateUrl: './kioskos.component.html',
  styleUrl: './kioskos.component.css',
})
export class KioskosComponent implements OnInit {
  loading = true;
  kiosks: Kiosk[] = [];
  offices: Office[] = [];
  kioskUrl = `${location.origin}/kiosko`;
  /** Código de activación: solo se muestra una vez, justo después de crearlo o regenerarlo. */
  newToken: string | null = null;
  copied = false;
  themes: { value: KioskTheme; label: string; icon: string }[] = [
    { value: 'light', label: 'Claro', icon: 'sun' },
    { value: 'dark', label: 'Oscuro', icon: 'moon-stars' },
    { value: 'system', label: 'Como la tablet', icon: 'circle-half' },
  ];

  isKioskModalOpen = false;
  kioskForm: FormGroup;

  constructor(
    private fb: FormBuilder,
    private kioskoService: KioskoService,
    private organizacionService: OrganizacionService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {
    this.kioskForm = this.fb.group({
      name: ['', [Validators.required, Validators.maxLength(120)]],
      office_id: [null as number | null, Validators.required],
    });
  }

  ngOnInit(): void {
    this.loadKiosks();
    this.organizacionService.offices().subscribe({
      next: (offices) => (this.offices = offices),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  loadKiosks(): void {
    this.kioskoService.list().subscribe({
      next: (kiosks) => {
        this.kiosks = kiosks;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  openKioskModal(): void {
    this.kioskForm.reset({ name: '', office_id: this.offices[0]?.id ?? null });
    this.isKioskModalOpen = true;
  }

  closeKioskModal(): void {
    this.isKioskModalOpen = false;
  }

  saveKiosk(): void {
    if (this.kioskForm.invalid) {
      this.kioskForm.markAllAsTouched();
      return;
    }
    const { name, office_id } = this.kioskForm.value;
    const done = this.dialog.processing();
    this.kioskoService.create(name, office_id).subscribe({
      next: (kiosk) => {
        done();
        this.isKioskModalOpen = false;
        this.showToken(kiosk.token ?? '');
        this.toast.success('Copia el código de activación antes de salir de esta pantalla.', {
          title: `Kiosko "${kiosk.name}" creado`,
          icon: 'display',
        });
        this.loadKiosks();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
        const errors = e instanceof HttpErrorResponse ? (e.error?.errors as Record<string, string[]>) : null;
        for (const [field, messages] of Object.entries(errors ?? {})) {
          this.kioskForm.get(field)?.setErrors({ server: messages[0] });
          this.kioskForm.get(field)?.markAsTouched();
        }
      },
    });
  }

  async regenerateToken(kiosk: Kiosk): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Generar un código nuevo para "${kiosk.name}"?`,
      text: 'El dispositivo que usa el código actual se desconectará y habrá que activarlo de nuevo.',
      confirmText: 'Generar código nuevo',
      variant: 'warning',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.kioskoService.regenerateToken(kiosk.id).subscribe({
      next: ({ token }) => {
        done();
        this.showToken(token);
        this.toast.success('Actívalo en el dispositivo con el código nuevo.', { title: 'Código regenerado', icon: 'key' });
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  async toggleActive(kiosk: Kiosk): Promise<void> {
    if (kiosk.is_active) {
      const confirmed = await this.dialog.confirm({
        title: `¿Desactivar "${kiosk.name}"?`,
        text: 'Nadie podrá checar en ese kiosko hasta que lo actives de nuevo.',
        confirmText: 'Desactivar',
        variant: 'danger',
      });
      if (!confirmed) {
        return;
      }
    }
    const done = this.dialog.processing();
    this.kioskoService.setActive(kiosk.id, !kiosk.is_active).subscribe({
      next: () => {
        done();
        this.toast.success(kiosk.name, { title: kiosk.is_active ? 'Kiosko desactivado' : 'Kiosko activado' });
        this.loadKiosks();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  setTheme(kiosk: Kiosk, theme: KioskTheme): void {
    const previous = kiosk.theme;
    if (previous === theme) return;
    kiosk.theme = theme; // se ve al momento; si falla se regresa
    this.kioskoService.setTheme(kiosk.id, theme).subscribe({
      next: () =>
        this.toast.success('La tablet lo aplica en menos de 5 minutos.', {
          title: `Tema de "${kiosk.name}": ${this.themes.find((t) => t.value === theme)?.label}`,
          duration: 2500,
        }),
      error: (e) => {
        kiosk.theme = previous;
        this.toast.error(errorMessage(e));
      },
    });
  }

  async removeKiosk(kiosk: Kiosk): Promise<void> {
    const confirmed = await this.dialog.confirm({
      title: `¿Eliminar "${kiosk.name}"?`,
      text: 'La tablet dejará de funcionar y volverá a pedir un código de activación. Las checadas que se hicieron en él se conservan. No se puede deshacer.',
      confirmText: 'Eliminar kiosko',
      variant: 'danger',
    });
    if (!confirmed) {
      return;
    }
    const done = this.dialog.processing();
    this.kioskoService.remove(kiosk.id).subscribe({
      next: () => {
        done();
        this.toast.success(kiosk.name, { title: 'Kiosko eliminado' });
        this.loadKiosks();
      },
      error: (e) => {
        done();
        this.toast.error(errorMessage(e));
      },
    });
  }

  async copyToken(token: string): Promise<void> {
    try {
      await navigator.clipboard.writeText(token);
      this.copied = true;
      this.toast.info('Pégalo en la pantalla del kiosko.', { title: 'Código copiado', icon: 'clipboard-check', duration: 2500 });
    } catch {
      this.toast.warning('Tu navegador no permitió copiar. Selecciona el código y cópialo a mano.');
    }
  }

  isFieldInvalid(field: string): boolean {
    const control = this.kioskForm.get(field);
    return control ? control.invalid && (control.dirty || control.touched) : false;
  }

  getErrorMessage(field: string): string {
    const control = this.kioskForm.get(field);
    if (!control?.errors) return '';
    if (control.hasError('server')) return control.errors['server'];
    if (control.hasError('required')) return 'Este campo es requerido';
    if (control.hasError('maxlength')) return `Máximo ${control.errors['maxlength'].requiredLength} caracteres`;
    return 'Campo inválido';
  }

  private showToken(token: string): void {
    this.copied = false;
    this.newToken = token;
  }
}
