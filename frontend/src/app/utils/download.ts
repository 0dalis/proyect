/** Guarda un archivo (PDF, CSV) que llegó como Blob con el nombre indicado. */
export function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}

/**
 * Abre un Blob en otra pestaña (para imprimir). Si se pasa `tab` (abierta antes
 * de la petición para que el navegador no la bloquee) se usa esa.
 */
export function openBlob(blob: Blob, tab: Window | null = null, filename = 'archivo.pdf'): void {
  const url = URL.createObjectURL(blob);
  const target = tab ?? window.open(url, '_blank');
  if (!target) {
    // Ventana bloqueada: mejor una descarga que nada
    URL.revokeObjectURL(url);
    saveBlob(blob, filename);
    return;
  }
  if (tab) {
    tab.location.href = url;
  }
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}
