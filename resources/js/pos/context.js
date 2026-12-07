import * as db from './db.js';

let context;
export let ready = Promise.resolve();
export function terminalId() {
    let id = localStorage.getItem('pos_terminal_id');
    if (!id) {
        id = crypto.randomUUID();
        localStorage.setItem('pos_terminal_id', id);
    }
    return id;
}

export function initialize(expected) {
    ready = (async () => {
        const key = `context:${expected.user_id}:${expected.cash_register_id}`;
        const stored = await db.get('meta', key);
        context = stored?.value;
        const stopped = await db.get('meta', `closing:${expected.cash_register_id}`);
        if (navigator.onLine) {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 8000);
            try {
                const response = await fetch('/pos/offline-context', {
                    signal: controller.signal,
                    method: 'POST', credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ terminal_id: terminalId(), cash_register_id: expected.cash_register_id }),
                });
                if (!response.ok) throw Object.assign(new Error('No se pudo habilitar el modo offline. Revisa la sesión y la caja.'), {
                    noFallback: response.status < 500 && response.status !== 429,
                });
                const fresh = await response.json();
                if (Number(fresh.user_id) !== Number(expected.user_id) || Number(fresh.branch_id) !== Number(expected.branch_id)) {
                    throw Object.assign(new Error('Cambió el usuario o la sucursal. Recarga el POS.'), { noFallback: true });
                }
                context = fresh;
                await db.put('meta', { key, value: context });
                await db.remove('meta', `closing:${expected.cash_register_id}`);
            } catch (error) {
                if (error.noFallback || !context || stopped) throw error;
            } finally {
                clearTimeout(timeout);
            }
        }
        if (!context?.token || Number(context.user_id) !== Number(expected.user_id)
            || Number(context.cash_register_id) !== Number(expected.cash_register_id) || context.terminal_id !== terminalId()) {
            throw new Error('Abre este POS con conexión antes de vender sin internet.');
        }
        await assertActive();
        return context;
    })();
    // El consumidor de ready muestra el error; evitar rechazo sin observar
    // mientras los módulos terminan de inicializar la página.
    ready.catch(() => {});
    return ready;
}

export function get() { return context; }
export async function assertActive() {
    if (!context || await db.get('meta', `closing:${context.cash_register_id}`)) {
        throw new Error('Esta terminal está cerrando la caja. Recarga el POS con conexión antes de vender.');
    }
}
