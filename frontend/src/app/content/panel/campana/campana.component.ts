import { NgClass, NgFor, NgIf } from '@angular/common';
import { Component, DestroyRef, ElementRef, HostListener, OnInit } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { NavigationEnd, Router, RouterLink } from '@angular/router';
import { filter } from 'rxjs';
import { PanelNotification } from '../../../models';
import { NOTIFICATION_STYLE, NotificacionService } from '../../../services/notificacion.service';
import { timeAgo } from '../../../utils/time-ago';

/**
 * Campana del menú superior con las notificaciones más recientes. Al abrir
 * una se marca leída y lleva a su pantalla (p. ej. Solicitudes). Se actualiza
 * al cambiar de vista y al volver a la pestaña (máx. una vez cada 30 s) y
 * siempre al abrirla.
 */
@Component({
  selector: 'app-campana',
  standalone: true,
  imports: [NgClass, NgFor, NgIf, RouterLink],
  templateUrl: './campana.component.html',
  styleUrl: './campana.component.css',
})
export class CampanaComponent implements OnInit {
  open = false;
  loading = false;
  style = NOTIFICATION_STYLE;
  timeAgo = timeAgo;

  constructor(
    public notificaciones: NotificacionService,
    private router: Router,
    private host: ElementRef<HTMLElement>,
    private destroyRef: DestroyRef,
  ) {}

  ngOnInit(): void {
    this.notificaciones.refreshLatest().subscribe({ error: () => undefined });
    this.router.events
      .pipe(
        filter((event) => event instanceof NavigationEnd),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe(() => this.notificaciones.refreshIfStale());
  }

  /** Al regresar a la pestaña después de tenerla en segundo plano. */
  @HostListener('document:visibilitychange')
  onVisible(): void {
    if (document.visibilityState === 'visible') {
      this.notificaciones.refreshIfStale();
    }
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: MouseEvent): void {
    if (!this.host.nativeElement.contains(event.target as Node)) {
      this.open = false;
    }
  }

  @HostListener('document:keydown.escape')
  close(): void {
    this.open = false;
  }

  toggle(): void {
    this.open = !this.open;
    if (this.open) {
      this.loading = true;
      this.notificaciones.refreshLatest().subscribe({
        next: () => (this.loading = false),
        error: () => (this.loading = false),
      });
    }
  }

  select(item: PanelNotification): void {
    this.open = false;
    const go = () => {
      if (item.link) {
        this.router.navigateByUrl(item.link);
      }
    };
    if (item.read_at) {
      go();
      return;
    }
    this.notificaciones.markRead(item).subscribe({ next: go, error: go });
  }

  markAll(): void {
    this.notificaciones.markAllRead().subscribe({ error: () => undefined });
  }
}
