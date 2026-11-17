import { NgIf } from '@angular/common';
import { Component, ElementRef, HostListener } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../../services/auth.service';
import { RatingService } from '../../../services/rating.service';
import { ToastService } from '../../../services/toast.service';
import { initialsOf } from '../../shippets/image-upload/image-upload.component';
import { ThemeToggleComponent } from '../../shippets/theme-toggle/theme-toggle.component';
import { CampanaComponent } from '../campana/campana.component';
import { LayoutService } from '../layout.service';

/** Barra superior fija: ubicación, tema, campana de notificaciones y menú del usuario. */
@Component({
  selector: 'app-topbar',
  standalone: true,
  imports: [NgIf, RouterLink, ThemeToggleComponent, CampanaComponent],
  templateUrl: './topbar.component.html',
  styleUrl: './topbar.component.css',
})
export class TopbarComponent {
  menuOpen = false;

  constructor(
    public auth: AuthService,
    public layout: LayoutService,
    private ratings: RatingService,
    private router: Router,
    private toast: ToastService,
    private host: ElementRef<HTMLElement>,
  ) {}

  get initials(): string {
    return initialsOf(this.auth.user?.name ?? '');
  }

  /** Cierra el menú del usuario al hacer clic fuera. */
  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.host.nativeElement.contains(event.target as Node)) {
      this.menuOpen = false;
    }
  }

  rate(): void {
    this.menuOpen = false;
    this.ratings.modalOpen = true;
  }

  logout(): void {
    this.menuOpen = false;
    const done = () => {
      this.toast.info('Cerraste sesión correctamente.', { title: 'Hasta pronto', icon: 'box-arrow-right' });
      this.router.navigate(['/login']);
    };
    this.auth.logout().subscribe({ next: done, error: done });
  }
}
