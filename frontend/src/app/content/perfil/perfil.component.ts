import { DatePipe, NgClass, NgFor, NgIf, NgSwitch, NgSwitchCase } from '@angular/common';
import { Component, OnInit } from '@angular/core';
import { forkJoin, Observable, of } from 'rxjs';
import { catchError } from 'rxjs/operators';
import { MyProfile, MySummary } from '../../models';
import { AuthService } from '../../services/auth.service';
import { PerfilService } from '../../services/perfil.service';
import { initialsOf } from '../shippets/image-upload/image-upload.component';
import { PageHeaderComponent } from '../shippets/page-header/page-header.component';
import { SkeletonComponent } from '../shippets/skeleton/skeleton.component';
import { PerfilAparienciaComponent } from './perfil-apariencia/perfil-apariencia.component';
import { PerfilDatosComponent } from './perfil-datos/perfil-datos.component';
import { PerfilJornadaComponent } from './perfil-jornada/perfil-jornada.component';
import { PerfilSeguridadComponent } from './perfil-seguridad/perfil-seguridad.component';

type Section = 'datos' | 'seguridad' | 'jornada' | 'apariencia';

/**
 * Mi perfil: identidad a la izquierda y una sección a la vez a la derecha.
 * Cada sección es un componente hijo en esta misma carpeta.
 */
@Component({
  selector: 'app-perfil',
  standalone: true,
  imports: [
    NgIf,
    NgFor,
    NgClass,
    NgSwitch,
    NgSwitchCase,
    DatePipe,
    PageHeaderComponent,
    SkeletonComponent,
    PerfilDatosComponent,
    PerfilSeguridadComponent,
    PerfilJornadaComponent,
    PerfilAparienciaComponent,
  ],
  templateUrl: './perfil.component.html',
  styleUrl: './perfil.component.css',
})
export class PerfilComponent implements OnInit {
  loading = true;
  profile: MyProfile | null = null;
  summary: MySummary | null = null;
  section: Section = 'datos';

  constructor(
    public auth: AuthService,
    private perfilService: PerfilService,
  ) {}

  get initials(): string {
    return initialsOf(this.auth.user?.name ?? '');
  }

  trackById = (_: number, item: { id: Section }) => item.id;

  get sections(): { id: Section; label: string; icon: string }[] {
    return [
      { id: 'datos', label: 'Datos personales', icon: 'person-vcard' },
      { id: 'seguridad', label: 'Contraseña y seguridad', icon: 'shield-lock' },
      ...(this.auth.user?.employee ? [{ id: 'jornada' as const, label: 'Mi jornada', icon: 'calendar2-week' }] : []),
      { id: 'apariencia', label: 'Apariencia', icon: 'palette' },
    ];
  }

  ngOnInit(): void {
    this.loadProfile();
  }

  // Si una de las dos falla, la sección muestra su propio aviso (como el viejo)
  loadProfile(): void {
    const summary$: Observable<MySummary | null> = this.auth.user?.employee
      ? this.perfilService.summary().pipe(catchError(() => of(null)))
      : of(null);
    forkJoin({
      profile: this.perfilService.profile().pipe(catchError(() => of(null))),
      summary: summary$,
    }).subscribe(({ profile, summary }) => {
      this.profile = profile;
      this.summary = summary;
      this.loading = false;
    });
  }

  /** Cerrar sesiones o cambiar la contraseña deja solo esta sesión. */
  sessionsClosed(): void {
    if (this.profile) {
      this.profile = { ...this.profile, other_sessions: 0 };
    }
  }
}
