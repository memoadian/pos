// Compartido por Vite y el service worker. No depende del DOM ni mantiene
// una copia de la cola en memoria: todas las pestañas leen el mismo diario.
(function () {
    let dbPromise;
    function openDb() {
        if (!dbPromise) dbPromise = new Promise((resolve, reject) => {
            if (!globalThis.indexedDB) return reject(new Error('IndexedDB no disponible'));
            const request = indexedDB.open('pos_offline', 1);
            request.onupgradeneeded = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains('products')) {
                    db.createObjectStore('products', { keyPath: 'id' }).createIndex('barcode', 'barcode');
                }
                if (!db.objectStoreNames.contains('outbox')) db.createObjectStore('outbox', { keyPath: 'idempotency_key' });
                if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'key' });
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
        return dbPromise;
    }

    async function operation(storeName, mode, work) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction(storeName, mode);
            let result;
            transaction.oncomplete = () => resolve(result);
            transaction.onerror = transaction.onabort = () => reject(transaction.error || new Error('No se pudo guardar la venta'));
            work(transaction.objectStore(storeName), value => { result = value; });
        });
    }

    const getAll = name => operation(name, 'readonly', (store, done) => {
        const r = store.getAll(); r.onsuccess = () => done(r.result);
    });
    const get = (name, key) => operation(name, 'readonly', (store, done) => {
        const r = store.get(key); r.onsuccess = () => done(r.result);
    });
    const put = (name, value) => operation(name, 'readwrite', store => store.put(value));
    const remove = (name, key) => operation(name, 'readwrite', store => store.delete(key));
    const clear = name => operation(name, 'readwrite', store => store.clear());
    const replaceAll = (name, values) => operation(name, 'readwrite', store => {
        store.clear(); values.forEach(value => store.put(value));
    });

    async function mutate(key, transform) {
        return operation('outbox', 'readwrite', (store, done) => {
            const r = store.get(key);
            r.onsuccess = () => {
                const next = transform(r.result);
                if (next) store.put(next);
                done(next);
            };
        });
    }

    async function enqueue(sale) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(['outbox', 'meta'], 'readwrite');
            let result;
            let error;
            tx.oncomplete = () => resolve(result);
            tx.onerror = tx.onabort = () => reject(error || tx.error || new Error('No se pudo guardar la venta.'));
            const check = tx.objectStore('meta').get(`closing:${sale.context?.cash_register_id}`);
            check.onsuccess = () => {
                if (check.result) {
                    error = new Error('La terminal está cerrando esta caja. No se enviará un nuevo cobro.');
                    tx.abort();
                    return;
                }
                const store = tx.objectStore('outbox');
                const request = store.get(sale.idempotency_key);
                request.onsuccess = () => {
                    result = request.result || {
                        ...sale, status: 'pending', attempts: 0, error: null,
                        created_at: Date.now(), lease_until: 0,
                    };
                    if (!request.result) store.add(result);
                };
            };
        });
    }

    async function beginClosing(registerId) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(['outbox', 'meta'], 'readwrite');
            let error;
            tx.oncomplete = resolve;
            tx.onerror = tx.onabort = () => reject(error || tx.error);
            const request = tx.objectStore('outbox').getAll();
            request.onsuccess = () => {
                if (request.result.some(record => record.status !== 'synced'
                    && (!record.context || Number(record.context.cash_register_id) === Number(registerId)))) {
                    error = new Error('Hay ventas pendientes o con error. Sincronízalas antes de cerrar la caja.');
                    tx.abort();
                } else {
                    tx.objectStore('meta').put({ key: `closing:${registerId}`, value: true });
                }
            };
        });
    }

    async function all() {
        return (await getAll('outbox')).sort((a, b) => a.created_at - b.created_at
            || a.idempotency_key.localeCompare(b.idempotency_key));
    }

    // Un bloqueo atómico de IndexedDB impide que worker y pestañas envíen
    // simultáneamente el mismo registro. El servidor también es idempotente.
    async function claim(key) {
        let claimed = false;
        const owner = crypto.randomUUID();
        const record = await mutate(key, current => {
            if (!current || current.status !== 'pending' || current.lease_until > Date.now()) return null;
            claimed = true;
            return { ...current, lease_owner: owner, lease_until: Date.now() + 60000 };
        });
        return claimed ? record : null;
    }

    async function finish(record, patch) {
        return mutate(record.idempotency_key, current => {
            if (!current || current.lease_owner !== record.lease_owner) return null;
            return { ...current, ...patch, lease_until: 0, lease_owner: null };
        });
    }

    async function timedFetch(url, options = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 15000);
        try {
            return await fetch(url, { ...options, signal: controller.signal, credentials: 'same-origin', cache: 'no-store' });
        } finally {
            clearTimeout(timer);
        }
    }

    async function session() {
        const response = await timedFetch('/pos/sync-session', { headers: { Accept: 'application/json' } });
        if (response.status === 401 || response.status === 419 || response.redirected) {
            throw Object.assign(new Error('Inicia sesión de nuevo para sincronizar.'), { code: 'AUTH' });
        }
        if (!response.ok) throw new Error('El servidor no está disponible.');
        const data = await response.json();
        if (!data.user_id || !data.csrf_token) throw new Error('Sesión inválida.');
        return data;
    }

    async function send(key, auth, emit = () => {}) {
        const record = await claim(key);
        if (!record) return { busy: true };
        if (!record.context?.token) {
            await finish(record, { status: 'error', error: 'Venta antigua sin contexto original. Requiere revisión; no se reasignará automáticamente.' });
            emit({ type: 'rejected', record, message: 'Venta antigua sin caja original identificada.' });
            return { rejected: true };
        }
        if (Number(record.context.user_id) !== Number(auth.user_id)) {
            await finish(record, {});
            return { authRequired: true };
        }
        try {
            const response = await timedFetch('/pos/checkout', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': auth.csrf_token, 'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    items: record.items, payment_method: record.payment_method,
                    ...(record.payments ? { payments: record.payments } : {}),
                    client_id: record.client_id || null, context: record.context,
                    idempotency_key: record.idempotency_key, offline: record.offline,
                    sold_at: record.sold_at, offline_ref: record.offline ? record.offline_ref : null,
                }),
            });
            if ([401, 419].includes(response.status) || response.redirected) {
                throw Object.assign(new Error('Inicia sesión de nuevo para sincronizar.'), { code: 'AUTH' });
            }
            // 5xx, rate limiting, HTML y respuestas inciertas NO son rechazo
            // definitivo: se conservan para reintentar con la misma clave.
            if (response.status >= 500 || response.status === 429) throw new Error('Servidor temporalmente no disponible.');
            const data = await response.json();
            if (response.ok && data.success) {
                await finish(record, { status: 'synced', server_sale: data.sale, synced_at: Date.now(), error: null });
                emit({ type: 'synced', record, sale: data.sale });
                return { sale: data.sale };
            }
            if (![403, 404, 409, 422].includes(response.status)) throw new Error('Respuesta no confirmada.');
            const message = data.message || 'El servidor rechazó la venta.';
            await finish(record, { status: 'error', error: message, attempts: record.attempts + 1 });
            emit({ type: 'rejected', record, message });
            return { rejected: true, message };
        } catch (error) {
            await finish(record, { offline: true, error: error.message });
            emit({ type: error.code === 'AUTH' ? 'auth-required' : 'network-error', record });
            return { retry: true, authRequired: error.code === 'AUTH' };
        }
    }

    async function flush(emit = () => {}) {
        const records = (await all()).filter(record => record.status === 'pending');
        if (!records.length) return { synced: 0 };
        let auth;
        try { auth = await session(); } catch (error) {
            emit({ type: error.code === 'AUTH' ? 'auth-required' : 'network-error' });
            return { retry: error.code !== 'AUTH', authRequired: error.code === 'AUTH' };
        }
        let synced = 0;
        for (const record of records) {
            if (record.context && Number(record.context.user_id) !== Number(auth.user_id)) continue;
            const result = await send(record.idempotency_key, auth, emit);
            if (result.sale) synced++;
            if (result.retry || result.authRequired || result.busy) return { ...result, synced };
        }
        return { synced };
    }

    globalThis.PosOfflineRuntime = {
        getAll, get, put, remove, clear, replaceAll, mutate, enqueue, beginClosing, all, claim, session, send, flush,
    };
})();
