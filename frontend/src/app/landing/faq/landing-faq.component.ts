import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

/** Preguntas frecuentes en acordeón (la primera abierta). */
@Component({
  selector: 'app-landing-faq',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-faq.component.html',
  styleUrl: './landing-faq.component.css',
})
export class LandingFaqComponent {
  openFaq: number | null = 0;

  faqs = [
    {
      q: '¿Qué pasa si un empleado no quiere instalar la app?',
      a: 'Puede checar en el kiosko con su credencial QR o con su número de empleado y PIN. Todas las checadas llegan al mismo reporte.',
    },
    {
      q: '¿La huella o el rostro se guardan en sus servidores?',
      a: 'No. La biometría nunca sale del celular: el teléfono solo confirma que es su dueño y firma la checada con una llave segura.',
    },
    {
      q: '¿Cómo evitan que alguien cheque por otro en el kiosko?',
      a: 'El kiosko toma una foto en cada checada. Si una credencial se pierde, la regeneras y la anterior deja de funcionar.',
    },
    {
      q: '¿Mis datos están separados de otras empresas?',
      a: 'Sí. Los planes Free y Básico comparten una base aislada por empresa, Plus usa una base exclusiva para clientes Plus, y Premium tiene una base de datos dedicada.',
    },
    {
      q: '¿Necesito tarjeta para la prueba?',
      a: 'No. Registras tu empresa, confirmas tu correo y empiezas tu periodo de prueba.',
    },
  ];

  toggleFaq(index: number): void {
    this.openFaq = this.openFaq === index ? null : index;
  }
}
