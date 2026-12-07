import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';
import { webcrypto } from 'node:crypto';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const view = readFileSync(new URL('../../resources/views/pos/index.blade.php', import.meta.url), 'utf8');
const checkout = view.slice(view.indexOf('    window.processCheckout = async function() {'), view.indexOf('    // Ticket / Resumen de venta'));

function setup({ storageError = false } = {}) {
    const events = [];
    let queued;
    const button = {};
    const surface = {};
    const scope = {
        window: {}, document: { getElementById: id => id === 'checkoutBtn' ? button : surface },
        crypto: webcrypto, checkoutReady: true, checkoutBusy: false, currentOrderKey: null,
        paymentMethodSelect: { value: 'efectivo' }, amountReceivedInput: { value: '10' },
        cart: {
            items: [{ product_id: 1, quantity: 1, unit_price: 10 }],
            getTotal: () => 10, toPayload() { return this.items; },
            save(strict) { if (strict) events.push('save-key'); },
            render() {},
        },
        PosOffline: {
            context: { assertActive: async () => {}, get: () => ({ user_id: 1, cash_register_id: 2, token: 'signed' }) },
            connection: { isOnline: () => true },
            outbox: {
                add: async record => {
                    events.push('persist');
                    if (storageError) throw new Error('Cuota agotada');
                    queued = structuredClone(record);
                    return queued;
                },
                find: async () => queued,
                remove: async () => { queued = null; },
            },
            sync: {
                scheduleBackgroundSync: async () => false,
                send: async key => {
                    assert.equal(queued.idempotency_key, key);
                    events.push('send');
                    return { sale: { id: 1 } };
                },
            },
        },
        resetSearchState() {}, resetCashAmount() {},
        openTicketModal: () => events.push('ticket'),
        showToast: message => events.push(message),
    };
    const context = createContext(scope);
    runInContext(checkout, context);
    return { context, events, button, surface };
}

test('el checkout persiste clave y payload antes del POST y bloquea doble clic', async () => {
    const { context, events, surface } = setup();
    await Promise.all([context.window.processCheckout(), context.window.processCheckout()]);
    assert.deepEqual(events, ['save-key', 'persist', 'send', 'ticket']);
    assert.equal(context.cart.items.length, 0);
    assert.equal(context.currentOrderKey, null);
    assert.equal(surface.inert, false);
});

test('un fallo de persistencia no envía ni confirma una venta', async () => {
    const { context, events, button } = setup({ storageError: true });
    await context.window.processCheckout();
    assert.deepEqual(events, ['save-key', 'persist', 'Cuota agotada']);
    assert.equal(context.cart.items.length, 1);
    assert.equal(button.disabled, false);
});
