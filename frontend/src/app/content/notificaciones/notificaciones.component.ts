import { DatePipe, NgClass, NgFor, NgIf } from '@angular/common';
import { Component, Input, OnInit } from '@angular/core';
import { Router } from '@angular/router';
import { InboxItem, PanelNotification } from '../../models';
import { AuthService } from '../../services/auth.service';
import { NOTIFICATION_STYLE, NotificacionService } from '../../services/notificacion.service';
import { ToastService } from '../../services/toast.service';
import { errorMessage } from '../../utils/error-message';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { PAGE_SIZES, PaginatorComponent } from '../shippets/paginator/paginator.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';

type Tab = 'historial' | 'avisos' | 'noticias';

/**
 * Historial de la campana (solicitudes por revisar, decisiones y avisos) y,
 * para quien es empleado, los avisos y las noticias de la empresa.
 */
@Component({
  selector: 'app-notificaciones',
  standalone: true,
  imports: [NgIf, NgFor, NgClass, DatePipe, PageHeaderComponent, SkeletonComponent, PaginatorComponent],
  templateUrl: './notificaciones.component.html',
  styleUrl: './notificaciones.component.css',
})
export class NotificacionesComponent implements OnInit {
  /** ?tab=avisos desde la campana. */
  @Input('tab') tabParam?: string;

  loading = true;
  tab: Tab = 'historial';
  onlyUnread = false;
  history: PanelNotification[] = [];
  page = 1;
  lastPage = 1;
  total = 0;
  perPage = PAGE_SIZES[0];
  inbox: InboxItem[] = [];
  news: InboxItem[] = [];
  style = NOTIFICATION_STYLE;

  constructor(
    public auth: AuthService,
    public notificaciones: NotificacionService,
    private toast: ToastService,
    private router: Router,
  ) {}

  /** Avisos y noticias son para quien está ligado a un empleado. */
  get isEmployee(): boolean {
    return !!this.auth.user?.employee;
  }

  get items(): InboxItem[] {
    return this.tab === 'avisos' ? this.inbox : this.news;
  }

  ngOnInit(): void {
    if ((this.tabParam === 'avisos' || this.tabParam === 'noticias') && this.isEmployee) {
      this.tab = this.tabParam;
    }
    this.loadHistory();
    this.loadAnnouncements();
  }

  loadHistory(page = 1): void {
    this.notificaciones.list({ unread: this.onlyUnread, page, per_page: this.perPage }).subscribe({
      next: (response) => {
        this.history = response.data;
        this.total = response.total;
        this.page = response.current_page;
        this.lastPage = response.last_page;
        this.loading = false;
      },
      error: (e) => {
        this.loading = false;
        this.toast.error(errorMessage(e));
      },
    });
  }

  loadAnnouncements(): void {
    if (!this.isEmployee) {
      return;
    }
    this.notificaciones.inbox().subscribe({
      next: (items) => (this.inbox = items),
      error: (e) => this.toast.error(errorMessage(e)),
    });
    this.notificaciones.news().subscribe({
      next: (items) => (this.news = items),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  setFilter(onlyUnread: boolean): void {
    this.onlyUnread = onlyUnread;
    this.loadHistory();
  }


  open(item: PanelNotification): void {
    const go = () => {
      this.markHistoryRead((i) => i.id === item.id);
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
    this.notificaciones.markAllRead().subscribe({
      next: () => this.markHistoryRead(() => true),
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  markAnnouncementRead(item: InboxItem): void {
    this.notificaciones.markInboxRead(item.id).subscribe({
      next: () => {
        this.inbox = this.inbox.map((i) =>
          i.id === item.id ? { ...i, pivot: { read_at: new Date().toISOString() } } : i,
        );
      },
      error: (e) => this.toast.error(errorMessage(e)),
    });
  }

  private markHistoryRead(match: (item: PanelNotification) => boolean): void {
    const now = new Date().toISOString();
    this.history = this.history.map((item) => (match(item) && !item.read_at ? { ...item, read_at: now } : item));
  }
}
