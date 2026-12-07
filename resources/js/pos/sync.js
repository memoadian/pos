import './db.js';
import * as outbox from './outbox.js';
import * as connection from './connection.js';

const runtime = globalThis.PosOfflineRuntime;
const listeners = new Set();
let syncing = false;
let backgroundAvailable = null;
export const canSyncInBackground = () => backgroundAvailable;
export const isSyncing = () => syncing;
export function onEvent(fn) { listeners.add(fn); return () => listeners.delete(fn); }
function emit(event) {
    listeners.forEach(fn => { try { fn(event); } catch (e) { console.error(e); } });
}

export async function scheduleBackgroundSync() {
    try {
        if (!('serviceWorker' in navigator)) throw new Error('No disponible');
        // getRegistration no espera indefinidamente si el SW no se instala.
        const registration = await navigator.serviceWorker.getRegistration();
        if (!registration?.sync) throw new Error('No disponible');
        await registration.sync.register('pos-outbox');
        backgroundAvailable = true;
    } catch {
        backgroundAvailable = false;
    }
    emit({ type: 'background-support' });
    return backgroundAvailable;
}

export async function flush() {
    if (syncing || !connection.isOnline()) return { skipped: true };
    syncing = true;
    emit({ type: 'start' });
    try { return await runtime.flush(emit); }
    catch (error) {
        emit({ type: 'storage-error', message: error.message });
        return { retry: true };
    }
    finally { syncing = false; emit({ type: 'done' }); }
}

export async function send(key) {
    try { return await runtime.send(key, await runtime.session(), emit); }
    catch (error) {
        emit({ type: error.code === 'AUTH' ? 'auth-required' : 'network-error' });
        return { retry: true, authRequired: error.code === 'AUTH' };
    }
}

export async function retryErrors() {
    for (const record of await outbox.all()) {
        // Nunca adoptar una cola antigua de usuario/caja desconocidos.
        if (record.status === 'error' && record.context?.token) {
            await outbox.update(record.idempotency_key, { status: 'pending', error: null });
        }
    }
    await scheduleBackgroundSync();
    return flush();
}

export function start() {
    connection.onChange(online => { if (online) flush(); });
    setInterval(flush, 30000);
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', event => {
            if (event.data?.type === 'pos-sync') emit(event.data.event);
        });
    }
    flush();
}
