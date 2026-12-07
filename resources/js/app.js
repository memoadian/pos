import './bootstrap';
import * as connection from './pos/connection.js';
import * as catalog from './pos/catalog.js';
import * as outbox from './pos/outbox.js';
import * as sync from './pos/sync.js';
import * as context from './pos/context.js';

// Expuesto para que el script inline de resources/views/pos/index.blade.php
// lo use: ese script corre en el DOMContentLoaded, que siempre dispara
// despues de que este modulo (cargado via @vite, type=module=deferred) ya
// se ejecuto, asi que window.PosOffline ya existe cuando se necesita.
window.PosOffline = { connection, catalog, outbox, sync, context };

// El Service Worker y el heartbeat solo tienen sentido dentro del POS: es
// la unica pantalla que necesita seguir funcionando sin servidor.
if (location.pathname.startsWith('/pos')) {
    const root = document.querySelector('[data-pos-context]');
    if (root) {
        const expected = JSON.parse(root.dataset.posContext);
        catalog.configure(expected);
        context.initialize(expected);
    }
    if ('serviceWorker' in navigator) {
        // Requiere HTTPS (o localhost); en el resto de entornos el registro
        // simplemente falla y el POS sigue funcionando online-only.
        navigator.serviceWorker.register('/sw.js').then(() => sync.scheduleBackgroundSync()).catch((e) => {
            console.error('No se pudo registrar el Service Worker:', e);
        });
    }

    if (navigator.storage && navigator.storage.persist) {
        // Best-effort: evita que el navegador borre IndexedDB (catalogo y
        // ventas pendientes) por presion de espacio.
        navigator.storage.persist().catch(() => {});
    }

    connection.start();
    sync.start();
}

// Se aplica también si el cajero llega al cierre desde "Mi Caja", no solo
// desde el enlace del POS. Los errores cuentan igual que los pendientes.
document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-offline-close]');
    if (!form || form.dataset.cleared === 'true') return;
    event.preventDefault();
    const error = form.querySelector('[data-offline-close-error]');
    const button = form.querySelector('[type="submit"]');
    if (button.disabled) return;
    error.hidden = true;
    button.disabled = true;
    try {
        const registerId = Number(form.dataset.offlineClose);
        if ((await outbox.unresolvedForRegister(registerId)).length) {
            throw new Error('Hay ventas pendientes o con error en este navegador. Sincronízalas antes de cerrar la caja.');
        }
        // Revoca el cobro local en todas las pestañas ANTES de liberar la
        // terminal en el servidor. Solo un nuevo enrolamiento online la abre.
        await globalThis.PosOfflineRuntime.beginClosing(registerId);
        const response = await fetch('/cash-register/offline-clearance', {
            method: 'POST', credentials: 'same-origin',
            headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value,
            },
            body: JSON.stringify({ cash_register_id: registerId, terminal_id: context.terminalId(), pending_count: 0 }),
        });
        if (!response.ok) throw new Error('No se pudo conciliar la terminal. Verifica tu conexión y sesión.');
        // Revisar otra vez por si otra pestaña terminó un cobro durante el cierre.
        if ((await outbox.unresolvedForRegister(registerId)).length) throw new Error('Aparecieron ventas pendientes. No cierres la caja.');
        form.dataset.cleared = 'true';
        HTMLFormElement.prototype.submit.call(form);
    } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
        error.focus();
        button.disabled = false;
    }
});

// Imprime un ticket en un iframe aislado, con su propia hoja de estilos y sin
// el layout de la app (sidebar, header, etc). Imprimir directo sobre la
// pagina (window.print + @media print) hace que el alto de pagina "auto" de
// las impresoras termicas tome el alto de TODO el documento oculto, no solo
// el del ticket, y salga un recibo carisimo de largo.
window.printTicket = function (bodyHtml) {
    let iframe = document.getElementById('ticket-print-frame');
    if (!iframe) {
        iframe = document.createElement('iframe');
        iframe.id = 'ticket-print-frame';
        iframe.setAttribute('aria-hidden', 'true');
        iframe.style.cssText = 'position:fixed; width:0; height:0; border:0; visibility:hidden;';
        document.body.appendChild(iframe);
    }

    const stylesheets = Array.from(document.querySelectorAll('link[rel="stylesheet"]'))
        .map((link) => `<link rel="stylesheet" href="${link.href}">`)
        .join('');

    const doc = iframe.contentDocument;
    doc.open();
    doc.write(`<!doctype html>
<html>
<head>
<meta charset="utf-8">
${stylesheets}
<style>@page { size: 80mm auto; margin: 0; } html, body { margin: 0; padding: 0; }</style>
</head>
<body class="font-mono text-xs leading-relaxed w-[80mm] mx-auto p-2">${bodyHtml}</body>
</html>`);
    doc.close();

    const triggerPrint = () => {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
    };

    // Pequeño margen para que las hojas de estilo externas terminen de
    // aplicarse antes de imprimir (el load del iframe no lo garantiza).
    setTimeout(triggerPrint, 250);
};
