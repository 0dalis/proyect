import { Injectable } from '@angular/core';
import { Title } from '@angular/platform-browser';
import { RouterStateSnapshot, TitleStrategy } from '@angular/router';
import { LayoutService } from './layout.service';

/** Usa el `title` de cada ruta para la pestaña del navegador y la barra superior. */
@Injectable({ providedIn: 'root' })
export class PageTitleStrategy extends TitleStrategy {
  constructor(
    private title: Title,
    private layout: LayoutService,
  ) {
    super();
  }

  override updateTitle(snapshot: RouterStateSnapshot): void {
    const pageTitle = this.buildTitle(snapshot) ?? '';
    this.layout.pageTitle = pageTitle;
    this.title.setTitle(pageTitle ? `${pageTitle} · AsistControl` : 'AsistControl · Control de asistencia');
  }
}
