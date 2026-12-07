import './db.js';

const runtime = globalThis.PosOfflineRuntime;
export const all = runtime.all;
export const add = runtime.enqueue;
export const find = key => runtime.get('outbox', key);
export const remove = key => runtime.remove('outbox', key);
export const update = (key, patch) => runtime.mutate(key, current => current ? { ...current, ...patch } : null);
export async function pendingCount() {
    return (await all()).filter(record => record.status === 'pending').length;
}
export async function errorCount() {
    return (await all()).filter(record => record.status === 'error').length;
}
export async function unresolvedForRegister(registerId) {
    return (await all()).filter(record => record.status !== 'synced'
        && (!record.context || Number(record.context.cash_register_id) === Number(registerId)));
}
