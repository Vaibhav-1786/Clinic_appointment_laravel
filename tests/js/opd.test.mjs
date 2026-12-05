import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

globalThis.__ccTest = true;
async function boot(html) {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { url: 'http://localhost/' });
    Object.assign(globalThis, { window: dom.window, document: dom.window.document });
    const mod = await import(`../../resources/js/opd.js?${Math.random()}`);
    return { w: dom.window, mod };
}
const tick = () => new Promise((r) => setTimeout(r, 0));

test('bell shows unread count and inserts titles as text, never as HTML', async () => {
    const { w, mod } = await boot(`<div data-bell data-url="/n"><span data-bell-label></span><span data-bell-count hidden></span><ul data-bell-list></ul></div>`);
    const fetchImpl = async () => ({ ok: true, json: async () => ({ unread: 2, items: [{ id: 1, title: '<img src=x onerror=alert(1)>', read: false, when: 'now', url: '/notifications/1' }] }) });
    await mod.initBell(w.document, fetchImpl);
    assert.equal(w.document.querySelector('[data-bell-count]').textContent, '2');
    assert.equal(w.document.querySelector('[data-bell-list] img'), null);
    assert.match(w.document.querySelector('[data-bell-list] a').textContent, /<img/);
    assert.match(w.document.querySelector('[data-bell-label]').textContent, /2 unread/);
});

test('bell hides the badge when nothing is unread and says so for an empty list', async () => {
    const { w, mod } = await boot(`<div data-bell data-url="/n"><span data-bell-label></span><span data-bell-count></span><ul data-bell-list></ul></div>`);
    await mod.initBell(w.document, async () => ({ ok: true, json: async () => ({ unread: 0, items: [] }) }));
    assert.equal(w.document.querySelector('[data-bell-count]').hidden, true);
    assert.match(w.document.querySelector('[data-bell-list]').textContent, /No notifications/);
});

test('board refresh swaps in server HTML once, skips identical HTML and reports failures politely', async () => {
    const { w, mod } = await boot(`<div data-opd-live></div><div data-opd-board data-board-url="/b" data-poll-seconds="5"></div>`);
    let n = 0; let cb;
    const fetchImpl = async () => { n++; if (n === 3) throw new Error('x'); return { ok: true, text: async () => '<p id="t">A-001</p>' }; };
    mod.initBoard(w.document, fetchImpl, (f) => { cb = f; return 1; });
    await cb(); assert.equal(w.document.getElementById('t').textContent, 'A-001');
    const live1 = w.document.querySelector('[data-opd-live]').textContent;
    await cb(); assert.equal(w.document.querySelector('[data-opd-live]').textContent, live1);
    await cb(); assert.match(w.document.querySelector('[data-opd-live]').textContent, /Could not refresh/);
});

test('walk-in search needs 3 characters and renders matches as text with a chooser', async () => {
    const { w, mod } = await boot(`<form data-walkin-form data-search-url="/s"><input data-walkin-q><div data-walkin-results></div><p data-walkin-status></p><input type="hidden" name="patient_id"><span data-walkin-chosen></span></form>`);
    const fetchImpl = async () => ({ ok: true, json: async () => [{ id: 7, full_name: '<b>Asha</b>', patient_code: 'P7', phone: '******1234' }] });
    mod.initWalkInSearch(w.document, fetchImpl);
    const q = w.document.querySelector('[data-walkin-q]');
    q.value = 'as'; q.dispatchEvent(new w.Event('input'));
    await new Promise((r) => setTimeout(r, 350));
    assert.match(w.document.querySelector('[data-walkin-status]').textContent, /at least 3/);
    q.value = 'asha'; q.dispatchEvent(new w.Event('input'));
    await new Promise((r) => setTimeout(r, 350)); await tick();
    assert.equal(w.document.querySelector('[data-walkin-results] b'), null);
    w.document.querySelector('[data-walkin-results] button').click();
    assert.equal(w.document.querySelector('input[name=patient_id]').value, '7');
});
