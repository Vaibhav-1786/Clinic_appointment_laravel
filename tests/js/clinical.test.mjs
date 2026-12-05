import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

const FORM = `
<form>
  <input type="hidden" name="medicine_id" value="" data-medicine-id>
  <input name="medicine_name" list="meds" data-medicine-search="/doctor/medicines/search">
  <datalist id="meds"></datalist>
</form>`;
const json = (body, status = 200) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(body) });
const wait = (ms = 330) => new Promise((r) => setTimeout(r, ms));

async function boot(fetchImpl) {
    const dom = new JSDOM(`<!doctype html><body>${FORM}</body>`, { url: 'http://localhost/' });
    const w = dom.window;
    Object.assign(globalThis, { window: w, document: w.document, Event: w.Event });
    const { initMedicineSearch } = await import(`../../resources/js/clinical.js?${Math.random()}`);
    const api = initMedicineSearch(w.document, fetchImpl);
    return { w, api };
}
const type = (w, input, value) => { input.value = value; input.dispatchEvent(new w.Event('input', { bubbles: true })); };

test('does nothing on pages without the prescription form', async () => {
    const dom = new JSDOM('<!doctype html><body></body>');
    Object.assign(globalThis, { window: dom.window, document: dom.window.document });
    const { initMedicineSearch } = await import(`../../resources/js/clinical.js?${Math.random()}`);
    assert.equal(initMedicineSearch(dom.window.document), null);
});

test('does not query for fewer than 2 characters', async () => {
    let calls = 0;
    const { w, api } = await boot(() => { calls++; return json([]); });
    type(w, api.input, 'w');
    await wait();
    assert.equal(calls, 0);
});

test('fills the datalist from the server and sets medicine_id when a catalogue name is chosen', async () => {
    const { w, api } = await boot(() => json([{ id: 7, name: 'Warfarin', generic_name: 'warfarin sodium' }, { id: 9, name: 'Aspirin', generic_name: 'Aspirin' }]));
    type(w, api.input, 'war');
    await wait();
    assert.equal(api.list.children.length, 2);
    assert.equal(api.list.children[0].value, 'Warfarin');
    assert.equal(api.list.children[0].textContent, 'Warfarin (warfarin sodium)');
    assert.equal(api.list.children[1].textContent, 'Aspirin');   // no duplicated generic label
    type(w, api.input, 'Warfarin');
    assert.equal(api.hidden.value, '7');
    type(w, api.input, 'Warfarin 5mg tablets');   // edited into free text: the catalogue link must be dropped
    assert.equal(api.hidden.value, '');
});

test('server text is never interpreted as HTML', async () => {
    const { w, api } = await boot(() => json([{ id: 1, name: '<img src=x onerror=alert(1)>', generic_name: null }]));
    type(w, api.input, 'img');
    await wait();
    assert.equal(api.list.querySelectorAll('img').length, 0);
    assert.equal(api.list.children[0].textContent, '<img src=x onerror=alert(1)>');
});

test('a failing or rate-limited lookup leaves free-text entry working', async () => {
    const { w, api } = await boot(() => json({}, 429));
    type(w, api.input, 'para');
    await wait();
    assert.equal(api.list.children.length, 0);
    assert.equal(api.hidden.value, '');
    const { w: w2, api: api2 } = await boot(() => Promise.reject(new Error('offline')));
    type(w2, api2.input, 'para');
    await wait();
    assert.equal(api2.list.children.length, 0);
});

test('a slow earlier response cannot overwrite a newer one', async () => {
    let n = 0;
    const { w, api } = await boot(() => {
        const mine = ++n;
        return mine === 1 ? new Promise((r) => setTimeout(() => r({ ok: true, status: 200, json: () => Promise.resolve([{ id: 1, name: 'Old', generic_name: null }]) }), 450))
            : json([{ id: 2, name: 'New', generic_name: null }]);
    });
    type(w, api.input, 'ol');
    await wait(300);
    type(w, api.input, 'new');
    await wait(900);
    assert.deepEqual([...api.list.children].map((o) => o.value), ['New']);
});
