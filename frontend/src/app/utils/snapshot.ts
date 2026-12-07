import type { Options } from 'html2canvas';

/**
 * html2canvas con el arreglo para Tailwind: html2canvas mide la línea base del
 * texto con un <img> de 1×1 en el body y el preflight (img { display:block })
 * rompe esa medida, así que el texto y los íconos salían corridos hacia abajo y
 * cortados. Se carga solo al usarse, no en el bundle inicial.
 */
export async function snapshot(node: HTMLElement, options: Partial<Options>): Promise<HTMLCanvasElement> {
  const fix = document.createElement('style');
  fix.textContent = 'body > div > img[src^="data:image/gif"] { display: inline; }';
  document.head.appendChild(fix);
  try {
    const { default: html2canvas } = await import('html2canvas');
    return await html2canvas(node, options);
  } finally {
    fix.remove();
  }
}
