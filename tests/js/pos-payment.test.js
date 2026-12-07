import { readFileSync } from 'node:fs';
import { runInContext, createContext } from 'node:vm';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const view = readFileSync(new URL('../../resources/views/pos/index.blade.php', import.meta.url), 'utf8');
const paymentCode = view.slice(
    view.indexOf("    const paymentMethodSelect = document.getElementById('paymentMethod');"),
    view.indexOf('    // Restaurar carrito guardado'),
);
const ticketCode = view.slice(view.indexOf('    function openTicketModal(sale) {'), view.indexOf('    function closeTicketModal() {'));

function element(value = '') {
    const classes = new Set();
    const listeners = {};
    return {
        value, textContent: '', innerHTML: '',
        classList: {
            toggle(name, enabled) { enabled ? classes.add(name) : classes.delete(name); },
            add(name) { classes.add(name); },
            remove(name) { classes.delete(name); },
            contains(name) { return classes.has(name); },
        },
        addEventListener(name, fn) { listeners[name] = fn; },
        dispatch(name) { listeners[name]?.(); },
    };
}

function setup() {
    const ids = ['paymentMethod', 'cashAmountSection', 'amountReceived', 'changeAmount',
        'mixedPaymentSection', 'mixedCardAmount', 'mixedTransferAmount', 'mixedCashDue'];
    const elements = Object.fromEntries(ids.map(id => [id, element()]));
    elements.paymentMethod.value = 'efectivo';
    const context = createContext({
        document: { getElementById: id => elements[id] },
        cart: { getTotal: () => 100 },
        currencySymbol: '$',
        ticketContent: element(),
        ticketModal: {
            open: false,
            showModal() { this.open = true; },
        },
        buildTicketHtml: sale => sale.payment_method,
    });
    runInContext(paymentCode + ticketCode, context);
    return { elements, context };
}

test('pago combinado calcula efectivo y cambio, y vuelve a efectivo tras el ticket', () => {
    const { elements: e, context } = setup();
    e.paymentMethod.value = 'mixto';
    e.paymentMethod.dispatch('change');
    e.mixedCardAmount.value = '40';
    e.mixedCardAmount.dispatch('input');
    assert.equal(e.mixedCashDue.textContent, 'Efectivo restante: $60.00');
    assert.equal(e.amountReceived.value, '60.00');
    e.amountReceived.value = '70';
    e.amountReceived.dispatch('input');
    assert.equal(e.changeAmount.textContent, '$10.00');
    runInContext("openTicketModal({payment_method: 'mixto'})", context);
    assert.equal(context.ticketContent.innerHTML, 'mixto');
    assert.equal(context.ticketModal.open, true);
    assert.equal(e.paymentMethod.value, 'efectivo');
    assert.equal(e.mixedCardAmount.value, '');
    assert.equal(e.mixedPaymentSection.classList.contains('hidden'), true);
    assert.equal(e.cashAmountSection.classList.contains('hidden'), false);
});

test('pagos digitales pueden cubrir todo el total o advertir un exceso', () => {
    const { elements: e } = setup();
    e.paymentMethod.value = 'mixto';
    e.paymentMethod.dispatch('change');
    e.mixedCardAmount.value = '40';
    e.mixedTransferAmount.value = '60';
    e.mixedTransferAmount.dispatch('input');
    assert.equal(e.mixedCashDue.textContent, 'Efectivo restante: $0.00');
    assert.equal(e.cashAmountSection.classList.contains('hidden'), true);
    e.mixedTransferAmount.value = '61';
    e.mixedTransferAmount.dispatch('input');
    assert.equal(e.mixedCashDue.textContent, 'Los importes digitales superan el total.');
});
