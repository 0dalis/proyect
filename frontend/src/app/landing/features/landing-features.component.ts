import { NgFor } from '@angular/common';
import { Component } from '@angular/core';
import { RevealDirective } from '../reveal.directive';

/** Funciones, app móvil contra modo kiosko, y roles. */
@Component({
  selector: 'app-landing-features',
  standalone: true,
  imports: [NgFor, RevealDirective],
  templateUrl: './landing-features.component.html',
})
export class LandingFeaturesComponent {
  features = [
    {
      icon: 'fingerprint',
      title: 'Huella, Face ID o PIN',
      text: 'El empleado checa desde su celular con la biometría del propio teléfono. Sin lectores extra.',
    },
    {
      icon: 'person-badge',
      title: 'Kiosko con credencial QR',
      text: 'Operadores y temporales checan con su credencial impresa o su PIN. No necesitan app ni celular.',
    },
    {
      icon: 'geo-alt',
      title: 'Geocerca por oficina',
      text: 'Define en el mapa un radio de 10 a 100 m. Guardamos la ubicación de cada checada.',
    },
    {
      icon: 'house-door',
      title: 'Home office',
      text: 'Días o empleados sin geocerca, pero con las mismas reglas de turno y retardos.',
    },
    {
      icon: 'moon-stars',
      title: 'Turnos de día y de noche',
      text: 'Tolerancia, retardos y faltas por turno. Turnos que cruzan la medianoche, como el del vigilante.',
    },
    {
      icon: 'check2-circle',
      title: 'Permisos y vacaciones',
      text: 'Justificaciones, avisos de llegada tarde o salida anticipada y vacaciones con aprobación por rol.',
    },
    {
      icon: 'bell',
      title: 'Avisos y noticias',
      text: 'Notificaciones push por área, oficina o rol, y un tablero de noticias en el kiosko.',
    },
    {
      icon: 'cash-coin',
      title: 'Pre-nómina y bonos (Plus y Premium)',
      text: 'Bonos de puntualidad y asistencia con reglas que tú configuras, como "menos de 3 retardos".',
    },
  ];

  appItems = [
    'Checa con huella, Face ID o el PIN del celular.',
    'O con un teclado numérico y su PIN del sistema.',
    'Valida que esté dentro de la geocerca de su oficina.',
    'Pide vacaciones y permisos, y recibe avisos push.',
  ];

  kioskItems = [
    'Una tableta o PC en la entrada, sin instalar nada.',
    'Credencial impresa con foto, datos y QR generados por el sistema.',
    'También pueden checar con número de empleado y PIN.',
    'Muestra las noticias de la empresa a quien no tiene usuario.',
  ];

  roles = [
    {
      name: 'Dueño',
      icon: 'key',
      text: 'La cuenta maestra. Todos los permisos, nombra administradores y decide qué puede hacer cada rol.',
    },
    {
      name: 'Administrador',
      icon: 'person-gear',
      text: 'Recursos Humanos: empleados, vacaciones, justificaciones, turnos, sueldos y bonos.',
    },
    {
      name: 'Gerente',
      icon: 'diagram-3',
      text: 'Ve a su área y autoriza justificaciones y retardos, si el dueño se lo permite.',
    },
    {
      name: 'Empleado',
      icon: 'person',
      text: 'Checa asistencia, pide permisos y vacaciones, y recibe los avisos de la empresa.',
    },
  ];
}
