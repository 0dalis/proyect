import { Routes } from '@angular/router';

export const routes: Routes = [
  { path: '', title: 'Jaly-System · Consultoría y desarrollo de software', loadComponent: () => import('./pages/home/home').then(m => m.Home) },
  { path: 'productos', title: 'Productos · Jaly-System', loadComponent: () => import('./pages/productos/productos').then(m => m.Productos) },
  { path: '**', redirectTo: '' },
];
