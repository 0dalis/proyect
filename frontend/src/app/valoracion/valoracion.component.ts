import { NgFor, NgSwitch, NgSwitchCase, NgSwitchDefault } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { PublicoService } from '../services/publico.service';
import { ToastService } from '../services/toast.service';
import { errorMessage } from '../utils/error-message';

/**
 * Valoración final. El enlace es único y llega en el último correo, cuando
 * ya se eliminaron los datos de la empresa. Solo se puede responder una vez.
 */
@Component({
  selector: 'app-valoracion',
  standalone: true,
  imports: [NgFor, NgSwitch, NgSwitchCase, NgSwitchDefault, ReactiveFormsModule, RouterLink, ThemeToggleComponent],
  templateUrl: './valoracion.component.html',
  styleUrl: './valoracion.component.css',
  host: { class: 'grid min-h-screen place-items-center px-4 py-10' },
})
export class ValoracionComponent implements OnInit {
  state: 'loading' | 'form' | 'done' | 'invalid' = 'loading';
  companyName = '';
  hovered = 0;
  sending = false;
  form: FormGroup;

  stars = [1, 2, 3, 4, 5];
  labels = ['', 'Muy mala', 'Mala', 'Regular', 'Buena', 'Excelente'];

  private token = '';

  constructor(
    private fb: FormBuilder,
    private publico: PublicoService,
    private toast: ToastService,
    private route: ActivatedRoute,
  ) {
    this.form = this.fb.nonNullable.group({
      rating: [0, Validators.min(1)],
      comment: ['', Validators.maxLength(2000)],
    });
  }

  ngOnInit(): void {
    this.token = this.route.snapshot.paramMap.get('token') ?? '';
    this.loadFeedback();
  }

  get rating(): number {
    return this.form.get('rating')!.value;
  }

  loadFeedback(): void {
    this.publico.feedback(this.token).subscribe({
      next: (info) => {
        this.companyName = info.company_name;
        this.state = info.submitted ? 'done' : 'form';
      },
      error: () => (this.state = 'invalid'),
    });
  }

  setRating(star: number): void {
    this.form.patchValue({ rating: star });
  }

  send(): void {
    this.sending = true;
    const comment = (this.form.get('comment')!.value as string).trim() || null;
    this.publico.sendFeedback(this.token, this.rating, comment).subscribe({
      next: () => {
        this.sending = false;
        this.state = 'done';
      },
      error: (e) => {
        this.sending = false;
        this.toast.error(errorMessage(e));
      },
    });
  }
}
