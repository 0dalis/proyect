import { Component, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { PRODUCTS } from '../../products';
import { preloadRecaptcha, sendContact } from '../../contact';

// Placas isométricas del hero: de abajo hacia arriba, la última (naranja) son los productos.
const LAYERS = [
  ['Consultoría', 'Diagnóstico y ruta'],
  ['Diseño', 'Flujos y prototipos'],
  ['Implementación', 'Puesta en marcha'],
  ['Desarrollo', 'Software a la medida'],
  ['Productos', 'AsistControl y más'],
];
const CX = 190, HW = 160, HH = 80, TH = 20, GAP = 58, BASE = 250;

@Component({
  selector: 'app-home',
  imports: [RouterLink],
  templateUrl: './home.html',
})
export class Home {
  protected readonly featured = PRODUCTS[0];
  protected readonly tech = ['Laravel', 'Angular', 'PHP', 'MySQL', 'Filament', 'Stripe', 'APIs REST', 'Apps móviles', 'Nube', 'Integraciones'];
  protected readonly people = [
    ['AR', 'Ana Ruiz', 'Ventas', '08:52', 'ok', 'A tiempo'],
    ['JM', 'Jorge Medina', 'Almacén', '09:14', 'late', 'Retardo'],
    ['LP', 'Lucía Pérez', 'Sistemas', '08:47', '', 'Home office'],
    ['CS', 'Carlos Soto', 'Administración', '08:58', 'ok', 'A tiempo'],
  ];

  protected readonly plates = LAYERS.map(([name, sub], i) => {
    const y = BASE - i * GAP, ly = y + HH + TH / 2 + 4;
    return {
      name, sub, ly, top: i === LAYERS.length - 1,
      left: `M${CX - HW} ${y + HH}L${CX} ${y + HH * 2}V${y + HH * 2 + TH}L${CX - HW} ${y + HH + TH}Z`,
      right: `M${CX} ${y + HH * 2}L${CX + HW} ${y + HH}V${y + HH + TH}L${CX} ${y + HH * 2 + TH}Z`,
      face: `M${CX} ${y}L${CX + HW} ${y + HH}L${CX} ${y + HH * 2}L${CX - HW} ${y + HH}Z`,
      lead: `M${CX + HW + 6} ${ly}H${CX + HW + 30}`,
    };
  });
  protected readonly labelX = CX + HW + 38;
  protected readonly shadow = { cx: CX, cy: BASE + HH * 2 + TH + 14, rx: HW + 10 };
  protected readonly tiles = [[-50, 0], [0, -25], [50, 0]].map(([dx, dy]) => {
    const x = CX + dx, y = BASE - (LAYERS.length - 1) * GAP + HH - 14 + dy;
    return `M${x} ${y - 14}L${x + 28} ${y}L${x} ${y + 14}L${x - 28} ${y}Z`;
  });

  protected readonly msg = signal<{ ok: boolean; text: string } | null>(null);
  protected readonly sending = signal(false);

  warm() { preloadRecaptcha(); }

  async send(e: Event) {
    e.preventDefault();
    const form = e.target as HTMLFormElement;
    const f = Object.fromEntries(new FormData(form)) as Record<string, string>;
    const bad = (['name', 'phone'] as const).find(k => !f[k].trim());
    if (bad || !(form.elements.namedItem('email') as HTMLInputElement).validity.valid) {
      this.msg.set({ ok: false, text: 'Escribe tu nombre, un teléfono y, si lo agregas, un correo válido.' });
      (form.elements.namedItem(bad ?? 'email') as HTMLElement).focus();
      return;
    }
    const { tipo, interes, message, ...rest } = f;
    this.sending.set(true);
    try {
      const text = await sendContact({ ...rest, message: `Tipo: ${tipo} · Me interesa: ${interes}${message.trim() ? '\n\n' + message.trim() : ''}` });
      this.msg.set({ ok: true, text });
      form.reset();
    } catch (err) {
      this.msg.set({ ok: false, text: (err as Error).message });
    } finally {
      this.sending.set(false);
    }
  }
}
