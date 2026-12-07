import { environment } from '../../environments/environment';

/**
 * Datos que aparecen en los documentos legales y pies de página.
 * Los valores entre corchetes son pendientes: complétalos antes de publicar.
 */
export const LEGAL = {
  product: 'AsistControl',
  /** Marca del proveedor (aún no es empresa constituida) */
  provider: environment.provider.name,
  providerUrl: environment.provider.url,
  /** Persona física que opera el servicio y responde legalmente mientras JALY SYSTEM no se constituya */
  owner: '[nombre completo del titular]',
  /** Debe coincidir con config/legal.php del backend */
  version: '2026-12',
  updatedAt: '3 de diciembre de 2026',
  privacyEmail: '[correo para temas de privacidad]',
  supportEmail: '[correo de soporte]',
  address: '[domicilio del titular]',
  jurisdiction: '[ciudad y estado para jurisdicción]',
} as const;

export const LEGAL_LINKS = [
  { path: '/legal/terminos', label: 'Términos de uso' },
  { path: '/legal/privacidad', label: 'Aviso de privacidad' },
  { path: '/legal/cookies', label: 'Política de cookies' },
] as const;
