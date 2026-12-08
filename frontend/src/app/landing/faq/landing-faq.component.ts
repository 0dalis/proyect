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
      q: '¿Dónde descargo la app?',
      a: 'La app para Android está en revisión en Google Play. Mientras tanto te compartimos el instalador (APK): pídelo en el formulario de contacto. La versión para iPhone viene pronto.',
    },
    {
      q: '¿La huella o el rostro se guardan en sus servidores?',
      a: 'No. La biometría nunca sale del celular: el teléfono solo confirma que es su dueño y firma la checada con una llave segura.',
    },
    {
      q: '¿Cómo evitan que alguien cheque por otro en el kiosko?',
      a: 'Cada credencial tiene un QR único y también se puede checar con número de empleado y PIN. Si una credencial se pierde, la regeneras y la anterior deja de funcionar.',
    },
    {
      q: '¿Mis datos están separados de otras empresas?',
      a: 'Sí. La información de cada empresa está aislada de las demás, y dentro de tu empresa cada quien ve solo lo que su rol le permite.',
    },
    {
      q: '¿Necesito tarjeta para empezar?',
      a: 'Para el plan Free, no: registras tu empresa, confirmas tu correo y listo. Los planes de pago incluyen días de prueba gratis y piden una tarjeta al iniciarlos; el primer cobro llega un día antes de que termine la prueba.',
    },
    {
      q: '¿El plan Free tiene anuncios?',
      a: 'Sí, la app de los empleados muestra anuncios en el plan Free. Tú y tus administradores no los ven, y los planes de pago no tienen anuncios.',
    },
  ];

  toggleFaq(index: number): void {
    this.openFaq = this.openFaq === index ? null : index;
  }
}
