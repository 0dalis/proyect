import { NgIf, NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, OnDestroy, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { MyRating } from '../../../models';
import { AuthService } from '../../../services/auth.service';
import { DialogService } from '../../../services/dialog.service';
import { RatingService } from '../../../services/rating.service';
import { ToastService } from '../../../services/toast.service';
import { errorMessage } from '../../../utils/error-message';
import { ModalComponent } from '../../shippets/modal/modal.component';
import { StarRatingComponent } from '../../shippets/star-rating/star-rating.component';

/** Segundos en el panel antes de pedir la calificación por primera vez. */
const ASK_AFTER_SECONDS = 20;

/**
 * Pide al dueño y a los administradores calificar AsistControl. Aparece solo
 * una vez si aún no califican ("Ahora no" lo pospone 14 días) y se puede abrir
 * desde el menú del usuario para cambiar la opinión.
 */
@Component({
  selector: 'app-calificacion',
  standalone: true,
  imports: [NgIf, NgSwitch, NgSwitchCase, NgSwitchDefault, ReactiveFormsModule, ModalComponent, StarRatingComponent],
  templateUrl: './calificacion.component.html',
  styleUrl: './calificacion.component.css',
})
export class CalificacionComponent implements OnInit, OnDestroy {
  existing: MyRating | null = null;
  saving = false;
  form!: FormGroup;

  private timer: ReturnType<typeof setTimeout> | undefined;

  constructor(
    private fb: FormBuilder,
    public ratings: RatingService,
    private auth: AuthService,
    private dialog: DialogService,
    private toast: ToastService,
  ) {}

  ngOnInit(): void {
    this.form = this.fb.group({
      score: [0, [Validators.required, Validators.min(1)]],
      comment: ['', Validators.maxLength(500)],
      allow_publish: [true],
    });
    this.loadRating();
  }

  ngOnDestroy(): void {
    clearTimeout(this.timer);
  }

  loadRating(): void {
    if (!this.auth.user?.can_rate) {
      return;
    }
    this.ratings.mine().subscribe({
      next: (rating) => {
        this.existing = rating;
        if (rating) {
          this.form.patchValue({ score: rating.score, comment: rating.comment ?? '', allow_publish: rating.allow_publish });
        } else if (!this.ratings.isSnoozed()) {
          this.timer = setTimeout(() => (this.ratings.modalOpen = true), ASK_AFTER_SECONDS * 1000);
        }
      },
      // Si falla no debe estorbar el panel
      error: () => undefined,
    });
  }

  later(): void {
    if (!this.existing) {
      this.ratings.snooze();
    }
    this.ratings.modalOpen = false;
  }

  save(): void {
    if (this.form.invalid) {
      return;
    }
    const value = this.form.value;
    this.saving = true;
    const done = this.dialog.processing();
    this.ratings
      .save({ score: value.score, comment: value.comment.trim() || null, allow_publish: value.allow_publish })
      .subscribe({
        next: (response) => {
          done();
          this.saving = false;
          this.existing = response.rating;
          this.ratings.modalOpen = false;
          this.toast.success('Tu opinión nos ayuda a mejorar AsistControl.', { title: '¡Gracias!', icon: 'heart' });
        },
        error: (e) => {
          done();
          this.saving = false;
          this.toast.error(errorMessage(e));
        },
      });
  }
}
