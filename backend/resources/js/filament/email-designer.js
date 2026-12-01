import grapesjs from 'grapesjs';
import es from 'grapesjs/locale/es';
import newsletter from 'grapesjs-preset-newsletter';
import 'grapesjs/dist/css/grapes.min.css';
import '../../css/filament/email-designer.css';

// Nombres en español de los bloques del preset de newsletter
const PRESET_LABELS = {
    sect100: '1 columna',
    sect50: '2 columnas',
    sect30: '3 columnas',
    sect37: '1/3 + 2/3',
    button: 'Botón simple',
    divider: 'Separador',
    text: 'Texto',
    'text-sect': 'Título y texto',
    image: 'Imagen',
    quote: 'Cita',
    link: 'Enlace',
    'link-block': 'Bloque enlace',
    'grid-items': 'Tarjetas',
    'list-items': 'Lista',
};

/**
 * Editor visual de correos (arrastrar y soltar) para las campañas del Super Admin.
 * Se monta en cada [data-email-designer] y guarda en el formulario de Livewire:
 * - data.html:   HTML con estilos en línea (lo que se envía).
 * - data.design: proyecto del editor (para seguir editando después).
 */

const FONT = "font-family:Arial,Helvetica,sans-serif;";

// Bloques propios: lo que más se usa en una promoción
const BLOCKS = [
    {
        id: 'ac-cupon',
        label: 'Cupón',
        media: '<svg viewBox="0 0 24 24" width="40"><path fill="currentColor" d="M4 6h16v4a2 2 0 0 0 0 4v4H4v-4a2 2 0 0 0 0-4z"/></svg>',
        content: `<table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0"><tr><td align="center">
            <table cellpadding="0" cellspacing="0" style="border:2px dashed #dc2626;border-radius:12px;background:#fef2f2"><tr><td align="center" style="padding:18px 32px;${FONT}">
              <div style="font-size:13px;color:#7f1d1d;letter-spacing:1px">TU CÓDIGO DE DESCUENTO</div>
              <div style="font-size:32px;font-weight:bold;color:#dc2626;letter-spacing:4px;margin-top:6px">BUENFIN30</div>
              <div style="font-size:13px;color:#7f1d1d;margin-top:6px">30% de descuento en tu plan</div>
            </td></tr></table>
          </td></tr></table>`,
    },
    {
        id: 'ac-boton',
        label: 'Botón',
        media: '<svg viewBox="0 0 24 24" width="40"><rect x="3" y="8" width="18" height="8" rx="4" fill="currentColor"/></svg>',
        content: `<table width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0"><tr><td align="center">
            <a href="https://asistcontrol.mx" style="display:inline-block;background:#020c68;color:#ffffff;text-decoration:none;padding:14px 28px;border-radius:10px;font-weight:bold;${FONT}">Ver planes</a>
          </td></tr></table>`,
    },
    {
        id: 'ac-saludo',
        label: 'Saludo',
        media: '<svg viewBox="0 0 24 24" width="40"><path fill="currentColor" d="M4 5h16v2H4zm0 4h10v2H4zm0 4h16v2H4zm0 4h12v2H4z"/></svg>',
        content: `<p style="${FONT}font-size:16px;line-height:1.6;color:#1f2937;margin:12px 0">Hola {nombre}, gracias por confiar en AsistControl para {empresa}.</p>`,
    },
    {
        id: 'ac-baja',
        label: 'Pie con baja',
        media: '<svg viewBox="0 0 24 24" width="40"><path fill="currentColor" d="M4 17h16v2H4zm4-4h8v2H8z"/></svg>',
        content: `<p style="${FONT}font-size:12px;color:#9ca3af;text-align:center;margin:24px 0">
            Recibes este correo por tu cuenta de AsistControl. <a href="{baja}" style="color:#9ca3af">Darte de baja</a></p>`,
    },
];

// Plantilla inicial para una campaña nueva
const STARTER = `<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4ff;padding:24px 0"><tr><td align="center">
  <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:16px">
    <tr><td style="background:#020c68;border-radius:16px 16px 0 0;padding:24px;text-align:center;${FONT}font-size:24px;font-weight:bold;color:#ffffff">AsistControl</td></tr>
    <tr><td style="padding:32px">
      <h1 style="${FONT}font-size:24px;color:#020c68;text-align:center;margin:0 0 12px">¡Tenemos algo para ti!</h1>
      <p style="${FONT}font-size:16px;line-height:1.6;color:#1f2937;margin:12px 0">Hola {nombre}, escribe aquí tu mensaje. Arrastra bloques desde el panel de la derecha y haz clic en cualquier texto para editarlo.</p>
      ${BLOCKS[0].content}
      ${BLOCKS[1].content}
    </td></tr>
  </table>
  ${BLOCKS[3].content}
</td></tr></table>`;

const wrap = (body) => `<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#f3f4ff">${body}</body></html>`;

function debounce(fn, ms) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), ms);
    };
}

function mount(el) {
    if (el.__designer) {
        return;
    }

    const host = el.closest('[wire\\:id]');
    const wire = host && window.Livewire?.find(host.getAttribute('wire:id'));
    if (!wire) {
        return;
    }

    const design = el.dataset.design ? JSON.parse(el.dataset.design) : null;
    const readOnly = el.dataset.readonly === '1';

    const editor = grapesjs.init({
        container: el.querySelector('[data-canvas]'),
        height: '780px',
        width: 'auto',
        storageManager: false,
        i18n: { locale: 'es', detectLocale: false, messages: { es } },
        projectData: design ?? { pages: [{ component: el.dataset.html || STARTER }] },
        plugins: [newsletter],
        pluginsOpts: { [newsletter]: { inlineCss: true } },
        assetManager: {
            upload: el.dataset.uploadUrl,
            uploadName: 'files',
            multiUpload: true,
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
        },
    });

    // Los del preset en español; los propios al inicio (las categorías salen en el orden de sus bloques)
    editor.on('load', () => {
        editor.Blocks.getAll().forEach((block) => {
            if (PRESET_LABELS[block.getId()]) {
                block.set({ label: PRESET_LABELS[block.getId()], category: { id: 'basicos', label: 'Estructura y básicos', open: false } });
            }
        });
        [...BLOCKS].reverse().forEach(({ id, ...block }) => editor.Blocks.add(id, { category: { id: 'asistcontrol', label: 'AsistControl', open: true }, ...block }, { at: 0 }));
        editor.Blocks.render();
    });

    // Campaña ya enviada: solo se puede ver
    if (readOnly) {
        editor.on('load', () => editor.getWrapper().onAll((component) => component.set({ editable: false, draggable: false, droppable: false, removable: false, copyable: false })));
        el.__designer = editor;
        return;
    }

    const sync = debounce(() => {
        // false = sin petición al servidor: viaja con el siguiente guardar
        wire.set(el.dataset.htmlPath, wrap(editor.runCommand('gjs-get-inlined-html')), false);
        wire.set(el.dataset.designPath, JSON.stringify(editor.getProjectData()), false);
    }, 400);

    editor.on('load', sync);
    editor.on('update', sync);
    el.__designer = editor;
}

const mountAll = () => document.querySelectorAll('[data-email-designer]').forEach(mount);

// Livewire carga después de este script o antes, según la página
document.addEventListener('livewire:initialized', mountAll);
document.addEventListener('livewire:navigated', mountAll);
window.addEventListener('load', mountAll);
if (window.Livewire?.find) {
    queueMicrotask(mountAll);
}
