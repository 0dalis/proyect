// Catálogo de productos: agrega un objeto aquí y aparece en /productos y en el pie de página.
export interface Product {
  slug: string;
  name: string;
  category: string;
  summary: string;
  features: string[];
  sectors: string[];
  url?: string; // sin url = próximamente
}

export const PRODUCTS: Product[] = [
  {
    slug: 'asistcontrol',
    name: 'AsistControl',
    category: 'Recursos humanos',
    summary:
      'Control de asistencia en la nube para equipos en oficina, en campo y en casa. Registra entradas y salidas, calcula retardos y prepara la información para nómina.',
    features: ['Kiosco y app móvil', 'Credencial digital', 'Turnos, áreas y oficinas', 'Home office', 'Bonos y periodos de nómina', 'Reportes programados'],
    sectors: ['Negocios', 'Empresas', 'Gobierno'],
    url: 'https://asistcontrol.mx',
  },
];
