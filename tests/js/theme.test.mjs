import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

const HTML = `<!doctype html><html data-bs-theme="light"><body>
  <i data-theme-icon class="bi"></i>
  <button data-theme-choice="light"></button>
  <button data-theme-choice="dark"></button>
  <button data-theme-choice="auto"></button>
</body></html>`;

async function boot({ stored = null, systemDark = false, storageBroken = false } = {}) {
    const dom = new JSDOM(HTML, { url: 'http://localhost/' });
    const { window } = dom;
    let listener = null;
    window.matchMedia = () => ({ get matches() { return systemDark; }, addEventListener: (_, fn) => { listener = fn; } });
    if (storageBroken) {
        Object.defineProperty(window, 'localStorage', { get() { throw new Error('denied'); } });
    } else if (stored) {
        window.localStorage.setItem('cc-theme', stored);
    }
    globalThis.window = window; globalThis.document = window.document;
    globalThis.localStorage = storageBroken ? undefined : window.localStorage;
    // fresh module instance per scenario (module reads window at import time)
    const mod = await import(`../../resources/js/theme.js?${Math.random()}`);
    mod.initTheme();
    return { window, root: window.document.documentElement, listener: () => listener, setSystem: (v) => { systemDark = v; } };
}
const click = (w, choice) => w.document.querySelector(`[data-theme-choice="${choice}"]`).click();

test('defaults to the system theme (light) when nothing is stored', async () => {
    const { root } = await boot();
    assert.equal(root.getAttribute('data-bs-theme'), 'light');
});

test('defaults to dark when the system prefers dark', async () => {
    const { root } = await boot({ systemDark: true });
    assert.equal(root.getAttribute('data-bs-theme'), 'dark');
});

test('stored preference wins over the system preference', async () => {
    const { root } = await boot({ stored: 'light', systemDark: true });
    assert.equal(root.getAttribute('data-bs-theme'), 'light');
});

test('clicking Dark switches the theme, persists it and updates the UI state', async () => {
    const { window, root } = await boot();
    click(window, 'dark');
    assert.equal(root.getAttribute('data-bs-theme'), 'dark');
    assert.equal(window.localStorage.getItem('cc-theme'), 'dark');
    const dark = window.document.querySelector('[data-theme-choice="dark"]');
    assert.equal(dark.getAttribute('aria-pressed'), 'true');
    assert.ok(dark.classList.contains('active'));
    assert.equal(window.document.querySelector('[data-theme-choice="light"]').getAttribute('aria-pressed'), 'false');
    assert.ok(window.document.querySelector('[data-theme-icon]').className.includes('bi-moon-stars-fill'));
});

test('Light then System round-trips and the icon follows', async () => {
    const { window, root } = await boot({ systemDark: true });
    click(window, 'light');
    assert.equal(root.getAttribute('data-bs-theme'), 'light');
    assert.ok(window.document.querySelector('[data-theme-icon]').className.includes('bi-sun-fill'));
    click(window, 'auto');
    assert.equal(root.getAttribute('data-bs-theme'), 'dark');
    assert.equal(window.localStorage.getItem('cc-theme'), 'auto');
    assert.ok(window.document.querySelector('[data-theme-icon]').className.includes('bi-circle-half'));
});

test('in System mode the theme follows OS changes live; explicit choices do not', async () => {
    const s = await boot({ stored: 'auto' });
    s.setSystem(true); s.listener()();
    assert.equal(s.root.getAttribute('data-bs-theme'), 'dark');

    const e = await boot({ stored: 'light' });
    e.setSystem(true); e.listener()();
    assert.equal(e.root.getAttribute('data-bs-theme'), 'light');
});

test('still switches for the page when localStorage is unavailable', async () => {
    const { window, root } = await boot({ storageBroken: true });
    click(window, 'dark');
    assert.equal(root.getAttribute('data-bs-theme'), 'dark');
});
