import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

async function boot(html) {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { url: 'http://localhost/' });
    const w = dom.window;
    Object.assign(globalThis, { window: w, document: w.document, Event: w.Event });
    const mod = await import(`../../resources/js/billing.js?${Math.random()}`);
    return { w, mod };
}

const PAY = `<form data-payment-form data-balance="250.00"><input name="amount"><button type="button" data-fill-balance>Pay full</button></form>`;
const DISC = `<form><select data-discount-type><option value="NONE">None</option><option value="FIXED">Fixed</option></select><input name="discount_value"><input name="discount_reason"></form>`;

test('"Pay full balance" copies the server-rendered balance into the amount box', async () => {
    const { w, mod } = await boot(PAY);
    mod.initPaymentForm(w.document);
    w.document.querySelector('[data-fill-balance]').click();
    assert.equal(w.document.querySelector('input[name=amount]').value, '250.00');
});

test('the button does nothing harmful when the balance is missing', async () => {
    const { w, mod } = await boot(`<form data-payment-form><input name="amount" value="5"><button type="button" data-fill-balance>x</button></form>`);
    mod.initPaymentForm(w.document);
    w.document.querySelector('[data-fill-balance]').click();
    assert.equal(w.document.querySelector('input[name=amount]').value, '');
});

test('discount fields are disabled for "No discount" and required otherwise', async () => {
    const { w, mod } = await boot(DISC);
    mod.initDiscountForm(w.document);
    const sel = w.document.querySelector('select');
    const val = w.document.querySelector('input[name=discount_value]');
    assert.equal(val.disabled, true);
    assert.equal(val.required, false);
    sel.value = 'FIXED';
    sel.dispatchEvent(new w.Event('change'));
    assert.equal(val.disabled, false);
    assert.equal(val.required, true);
    assert.equal(w.document.querySelector('input[name=discount_reason]').required, true);
});

test('the script contains no money arithmetic (the server is the only calculator)', async () => {
    const fs = await import('node:fs');
    const src = fs.readFileSync(new URL('../../resources/js/billing.js', import.meta.url), 'utf8');
    assert.equal(/parseFloat|Number\(|\*\s*0\.|toFixed/.test(src), false);
});
