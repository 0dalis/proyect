import { NgIf } from '@angular/common';
import { Component, OnInit, ViewChild } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Plan, Testimonials } from '../models';
import { AuthService } from '../services/auth.service';
import { PublicoService } from '../services/publico.service';
import { ThemeToggleComponent } from '../content/shippets/theme-toggle/theme-toggle.component';
import { LandingAppComponent } from './app/landing-app.component';
import { LandingContactComponent } from './contact/landing-contact.component';
import { LandingFaqComponent } from './faq/landing-faq.component';
import { LEGAL } from '../utils/legal';
import { LandingFeaturesComponent } from './features/landing-features.component';
import { LandingHeroComponent } from './hero/landing-hero.component';
import { LandingLftComponent } from './lft/landing-lft.component';
import { LandingPanelComponent } from './panel/landing-panel.component';
import { LandingPricingComponent } from './pricing/landing-pricing.component';
import { RevealDirective } from './reveal.directive';
import { LandingTestimonialsComponent } from './testimonials/landing-testimonials.component';

/**
 * Página pública. Carga los datos (planes, opiniones y configuración) y los
 * reparte a cada sección; las secciones viven en sus propias carpetas.
 */
@Component({
  selector: 'app-landing',
  standalone: true,
  imports: [
    NgIf,
    RouterLink,
    RevealDirective,
    ThemeToggleComponent,
    LandingHeroComponent,
    LandingFeaturesComponent,
    LandingPricingComponent,
    LandingTestimonialsComponent,
    LandingFaqComponent,
    LandingContactComponent,
    LandingAppComponent,
    LandingLftComponent,
    LandingPanelComponent,
  ],
  templateUrl: './landing.component.html',
  styleUrl: './ios-palette.css',
  host: { class: 'block bg-neutral-50 dark:bg-neutral-950' },
})
export class LandingComponent implements OnInit {
  @ViewChild(LandingContactComponent) contact?: LandingContactComponent;

  plans: Plan[] = [];
  plansError = false;
  /** Opiniones que el Super Admin eligió mostrar (null = la sección no sale). */
  testimonials: Testimonials | null = null;
  /** WhatsApp de ventas (lo configura el .env de Laravel). */
  readonly legal = LEGAL;
  whatsapp: string | null = null;
  supportEmail: string | null = null;

  // Calculadora de precios (también viaja en el formulario de contacto)
  employees = 20;

  constructor(
    public auth: AuthService,
    private publico: PublicoService,
  ) {}

  ngOnInit(): void {
    // Se pregunta por la sesión desde ya: así "Entrar" / "Prueba gratis" no
    // esperan a /me al hacer clic (el guard de invitados ya la tiene en caché).
    this.auth.loadUser().subscribe();
    this.loadPlans();
    this.loadTestimonials();
    this.loadConfig();
  }

  loadPlans(): void {
    this.publico.plans().subscribe({
      next: (plans) => (this.plans = plans),
      error: () => (this.plansError = true),
    });
  }

  loadTestimonials(): void {
    // Las opiniones son opcionales: si fallan, la sección no se muestra
    this.publico.testimonials().subscribe({
      next: (data) => (this.testimonials = data.items.length ? data : null),
      error: () => undefined,
    });
  }

  loadConfig(): void {
    this.publico.config().subscribe({
      next: (config) => {
        this.whatsapp = config.whatsapp_number ?? null;
        this.supportEmail = config.support_email ?? null;
      },
      error: () => undefined,
    });
  }

  get whatsappUrl(): string | null {
    if (!this.whatsapp) {
      return null;
    }
    const text = `Hola, me interesa AsistControl para ${this.employees} empleados. ¿Me ayudan con un plan a la medida?`;
    return `https://wa.me/${this.whatsapp}?text=${encodeURIComponent(text)}`;
  }

  /** "¿Necesitas más?" → baja al formulario con el mensaje ya escrito. */
  askForCustomPlan(): void {
    this.contact?.prefill(
      `Necesito un plan a la medida para ${this.employees} empleados.`,
    );
    document.getElementById('contacto-form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}
