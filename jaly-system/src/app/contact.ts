import { isDevMode } from '@angular/core';

// En desarrollo `ng serve` reenvía /api a Laravel (proxy.conf.json). En producción va directo a la API de AsistControl,
// cuyo CORS_ALLOWED_ORIGINS debe incluir el dominio de Jaly-System.
const API = isDevMode() ? '/api' : 'https://asistcontrol.mx/api';

interface Grecaptcha { ready(cb: () => void): void; execute(key: string, o: { action: string }): Promise<string>; }
let grecaptcha: Promise<Grecaptcha | null> | null = null;

// reCAPTCHA v3 con la clave pública que da GET /api/config; sin clave (desarrollo) no hay token y Laravel lo acepta.
function recaptcha(): Promise<Grecaptcha | null> {
  return grecaptcha ??= fetch(`${API}/config`)
    .then(r => r.json())
    .then(({ recaptcha_site_key: key }) => !key ? null : new Promise<Grecaptcha>((resolve, reject) => {
      const s = document.createElement('script');
      s.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(key)}`;
      s.onload = () => { const g = (window as any).grecaptcha as Grecaptcha; g.ready(() => resolve({ ready: g.ready, execute: (_k, o) => g.execute(key, o) })); };
      s.onerror = () => { grecaptcha = null; reject(new Error('No se pudo cargar reCAPTCHA.')); };
      document.head.appendChild(s);
    }))
    // Sin config (API caída) se sigue sin token: el POST dará el error real y legible.
    .catch(() => { grecaptcha = null; return null; });
}

export const preloadRecaptcha = () => recaptcha().catch(() => undefined);

/** Envía al POST /api/contact de AsistControl. Devuelve el mensaje de éxito o lanza Error con el primer error legible. */
export async function sendContact(data: Record<string, string>): Promise<string> {
  const g = await recaptcha();
  const recaptcha_token = g ? await g.execute('', { action: 'contact' }) : '';
  const res = await fetch(`${API}/contact`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ ...data, source: 'jaly', recaptcha_token }),
  }).catch(() => { throw new Error('No pudimos conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.'); });
  const body = await res.json().catch(() => ({}));
  if (res.ok) return body.message ?? 'Gracias por escribirnos.';
  if (res.status === 429) throw new Error('Demasiados intentos. Espera un minuto e inténtalo de nuevo.');
  const first = body.errors && Object.values(body.errors as Record<string, string[]>)[0]?.[0];
  throw new Error(first || body.message || 'No pudimos enviar tu mensaje. Inténtalo de nuevo.');
}
