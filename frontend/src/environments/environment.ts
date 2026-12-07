/**
 * En producción el panel y la API se sirven bajo el mismo dominio
 * (proxy inverso), igual que en desarrollo.
 */
export const environment = {
  production: true,
  apiUrl: '/api',
  csrfCookieUrl: '/sanctum/csrf-cookie',
  /**
   * Sesión por inactividad. idleMinutes debe ser igual a SESSION_LIFETIME
   * de Laravel (backend/.env).
   */
  session: {
    idleMinutes: 120,
    /** Aviso antes de cerrar la sesión. */
    warnMinutes: 5,
  },
  /** Marca del proveedor (menú, landing y documentos legales). Igual que PROVIDER_NAME/PROVIDER_URL de backend/.env */
  provider: {
    name: 'JALY SYSTEM',
    url: 'https://jaly-system.com',
  },
};
