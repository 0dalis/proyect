import { NgIf } from '@angular/common';
import { Component, EventEmitter, Input, OnChanges, OnDestroy, Output, SimpleChanges } from '@angular/core';
import { ToastService } from '../../../services/toast.service';

const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_SIZE = 2 * 1024 * 1024;

/** Iniciales (máximo 2 letras) que se muestran mientras no hay foto. */
export function initialsOf(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();
}

/**
 * Uso:
 *   <app-image-upload
 *     [photoUrl]="empleado.photo_url" label="Foto" [initials]="iniciales" [busy]="subiendo"
 *     (upload)="uploadPhoto($event)" (removed)="removePhoto()">
 *   </app-image-upload>
 *
 * Inputs: photoUrl (imagen actual o null), label ('Foto'), hint ('JPG, PNG o WebP · máximo 2 MB'),
 *         initials (respaldo sin foto), busy (false; mientras sube), canRemove (true),
 *         compact (false; solo los botones, sin vista previa ni título).
 * Outputs: upload: File (ya validado: tipo y 2 MB), removed: void.
 * Aquí solo se valida y se muestra la vista previa; quien lo usa sube el archivo
 * y actualiza photoUrl. Al pasar busy de true a false se descarta la vista previa.
 */
@Component({
  selector: 'app-image-upload',
  standalone: true,
  imports: [NgIf],
  templateUrl: './image-upload.component.html',
  styleUrl: './image-upload.component.css',
})
export class ImageUploadComponent implements OnChanges, OnDestroy {
  @Input() photoUrl: string | null = null;
  @Input() label = 'Foto';
  @Input() hint = 'JPG, PNG o WebP · máximo 2 MB';
  @Input() initials = '';
  @Input() busy = false;
  @Input() canRemove = true;
  @Input() compact = false;

  @Output() upload = new EventEmitter<File>();
  @Output() removed = new EventEmitter<void>();

  preview: string | null = null;

  constructor(private toast: ToastService) {}

  get url(): string | null {
    return this.preview ?? this.photoUrl;
  }

  ngOnChanges(changes: SimpleChanges): void {
    // Al terminar la subida (bien o mal) manda la imagen del servidor
    const busy = changes['busy'];
    if (busy && busy.previousValue && !busy.currentValue) {
      this.dropPreview();
    }
  }

  ngOnDestroy(): void {
    this.dropPreview();
  }

  pick(event: Event): void {
    const field = event.target as HTMLInputElement;
    const file = field.files?.[0] ?? null;
    field.value = '';
    if (!file) {
      return;
    }
    if (!ACCEPTED_TYPES.includes(file.type)) {
      this.toast.error('Usa una imagen JPG, PNG o WebP.', { title: 'Formato no válido' });
      return;
    }
    if (file.size > MAX_SIZE) {
      this.toast.error('La imagen no puede pesar más de 2 MB.', { title: 'Imagen muy pesada' });
      return;
    }
    this.dropPreview();
    this.preview = URL.createObjectURL(file);
    this.upload.emit(file);
  }

  remove(): void {
    this.dropPreview();
    this.removed.emit();
  }

  private dropPreview(): void {
    if (this.preview) {
      URL.revokeObjectURL(this.preview);
    }
    this.preview = null;
  }
}
