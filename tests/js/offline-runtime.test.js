import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { webcrypto } from 'node:crypto';
import { IDBFactory } from 'fake-indexeddb';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = readFileSync(new URL('../../public/pos-offline-runtime.js', import.meta.url), 'utf8');
const context = { token: 'signed', user_id: 1, branch_id: 2, cash_register_id: 3, device_id: 4, terminal_id: 'terminal' };
const record = (key = 'key', extra = {}) => ({
    idempotency_key: key, context, items: [{ product_id: 1, quantity: 1, unit_price: 10 }],
    payment_method: 'efectivo', offline: false, sold_at: '2026-12-04T00:00:00Z', offline_ref: 'OFF-KEY', ...extra,
});

function load(indexedDB = new IDBFactory(), fetch = async url => ({
    ok: true, status: 200, json: async () => url.endsWith('sync-session')
        ? { user_id: 1, csrf_token: 'fresh' } : { success: true, sale: { id: 42 } },
})) {
    const scope = { indexedDB, crypto: webcrypto, setTimeout, clearTimeout, AbortController, fetch };
    runInNewContext(source, scope);
    return { runtime: scope.PosOfflineRuntime, indexedDB };
}

test('el diario se recupera tras recarga y no reemplaza el intento original', async () => {
    const { runtime, indexedDB } = load();
    await runtime.enqueue(record());
    await runtime.enqueue(record('key', { items: [{ quantity: 999 }] }));
    const reloaded = load(indexedDB).runtime;
    assert.equal((await reloaded.all()).length, 1);
    assert.equal((await reloaded.all())[0].items[0].quantity, 1);
    await reloaded.flush();
    assert.equal((await runtime.get('outbox', 'key')).status, 'synced');
    assert.equal((await runtime.get('outbox', 'key')).server_sale.id, 42);
    assert.equal((await reloaded.flush()).synced, 0);
});

test('pestaña y service worker no envían a la vez la misma venta', async () => {
    let posts = 0;
    const fetch = async url => ({
        ok: true, status: 200, json: async () => {
            if (url.endsWith('sync-session')) return { user_id: 1, csrf_token: 'fresh' };
            posts++;
            return { success: true, sale: { id: 42 } };
        },
    });
    const { runtime, indexedDB } = load(new IDBFactory(), fetch);
    const worker = load(indexedDB, fetch).runtime;
    await runtime.enqueue(record());
    await Promise.all([runtime.flush(), worker.flush()]);
    assert.equal(posts, 1);
    assert.equal((await runtime.get('outbox', 'key')).status, 'synced');
});

test('fallos de red y 5xx se reintentan con la misma clave y contexto', async () => {
    const sent = [];
    let fail = true;
    const fetch = async (url, options) => {
        if (url.endsWith('sync-session')) return { ok: true, json: async () => ({ user_id: 1, csrf_token: 'fresh' }) };
        sent.push(JSON.parse(options.body));
        if (fail) return { ok: false, status: 503 };
        return { ok: true, status: 200, json: async () => ({ success: true, sale: { id: 42 } }) };
    };
    const { runtime } = load(new IDBFactory(), fetch);
    await runtime.enqueue(record());
    assert.equal((await runtime.flush()).retry, true);
    const stored = await runtime.get('outbox', 'key');
    assert.equal(stored.status, 'pending');
    assert.equal(stored.offline, true);
    fail = false;
    await runtime.flush();
    assert.equal(sent.length, 2);
    assert.equal(sent[0].idempotency_key, sent[1].idempotency_key);
    assert.deepEqual(sent[0].context, sent[1].context);
    assert.equal(sent[1].offline, true);
});

test('otra sesión no envía la cola ajena; registros antiguos se conservan para revisión', async () => {
    let posts = 0;
    const { runtime } = load(new IDBFactory(), async url => {
        if (url.endsWith('sync-session')) return { ok: true, json: async () => ({ user_id: 8, csrf_token: 'fresh' }) };
        posts++;
    });
    await runtime.enqueue(record());
    await runtime.enqueue(record('legacy', { context: undefined }));
    await runtime.flush();
    assert.equal(posts, 0);
    assert.equal((await runtime.get('outbox', 'key')).status, 'pending');
    assert.equal((await runtime.get('outbox', 'legacy')).status, 'error');
});

test('la conciliación bloquea pendientes y errores; no se encola después del cierre local', async () => {
    const { runtime } = load();
    await runtime.enqueue(record());
    await assert.rejects(runtime.beginClosing(3), /pendientes/);
    await runtime.mutate('key', current => ({ ...current, status: 'error' }));
    await assert.rejects(runtime.beginClosing(3), /pendientes/);
    await runtime.mutate('key', current => ({ ...current, status: 'synced' }));
    await runtime.beginClosing(3);
    await assert.rejects(runtime.enqueue(record('after-close')), /cerrando/);
    assert.equal((await runtime.all()).length, 1);
});

test('orden FIFO por fecha, no por la clave UUID de IndexedDB', async () => {
    const { runtime } = load();
    await runtime.enqueue(record('z'));
    await runtime.enqueue(record('a'));
    await runtime.mutate('z', current => ({ ...current, created_at: 1 }));
    await runtime.mutate('a', current => ({ ...current, created_at: 2 }));
    assert.equal((await runtime.all()).map(r => r.idempotency_key).join(','), 'z,a');
});

test('401 pausa sin marcar una venta como rechazada ni eliminarla', async () => {
    const events = [];
    const { runtime } = load(new IDBFactory(), async url => url.endsWith('sync-session')
        ? { ok: true, json: async () => ({ user_id: 1, csrf_token: 'fresh' }) }
        : { ok: false, status: 401 });
    await runtime.enqueue(record());
    assert.equal((await runtime.flush(event => events.push(event.type))).authRequired, true);
    assert.equal((await runtime.get('outbox', 'key')).status, 'pending');
    assert.ok(events.includes('auth-required'));
});
