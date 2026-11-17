import { Injectable } from '@angular/core';

/** Estado compartido entre el menú superior y el lateral del panel. */
@Injectable({ providedIn: 'root' })
export class LayoutService {
  sidebarOpen = false;
  /** Título de la ruta actual (lo pone PageTitleStrategy). */
  pageTitle = '';

  toggleSidebar(): void {
    this.sidebarOpen = !this.sidebarOpen;
  }

  closeSidebar(): void {
    this.sidebarOpen = false;
  }
}
