import { readFileSync } from 'node:fs';
import { createContext, runInContext } from 'node:vm';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const view = readFileSync(new URL('../../resources/views/sales/index.blade.php', import.meta.url), 'utf8');
const code = view.slice(view.indexOf('function updateInlinePayment(form) {'), view.indexOf("\ndocument.getElementById('salesTable').addEventListener('click'"));

test('editor inline muestra los importes y valida visualmente el resto', () => {
    const context = createContext({ currencySymbol: '$' });
    runInContext(code, context);
    const select = { value: 'tarjeta' };
    const mixed = { hidden: false };
    const inputs = [{ value: '20.25' }, { value: '79.75' }, { value: '' }];
    const remainder = { textContent: '' };
    const form = {
        dataset: { total: '100.00' },
        querySelector(selector) {
            return { '[data-method]': select, '[data-mixed-amounts]': mixed, '[data-remainder]': remainder }[selector];
        },
        querySelectorAll() { return inputs; },
    };
    context.updateInlinePayment(form);
    assert.equal(mixed.hidden, true);
    assert.equal(inputs[0].disabled, true);
    select.value = 'mixto';
    context.updateInlinePayment(form);
    assert.equal(mixed.hidden, false);
    assert.equal(inputs[0].disabled, false);
    assert.equal(remainder.textContent, 'Importes completos.');
    inputs[1].value = '70';
    context.updateInlinePayment(form);
    assert.equal(remainder.textContent, 'Faltan $9.75.');
    inputs[1].value = '90';
    context.updateInlinePayment(form);
    assert.equal(remainder.textContent, 'Excedente: $10.25.');
});
