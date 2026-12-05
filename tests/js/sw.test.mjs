import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
// public/sw.js is a classic script (package.json is type=module), so evaluate it in a sandbox with a CommonJS shim.
const ctx = { module: { exports: {} }, URL, Response, Headers };
vm.runInNewContext(readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8'), ctx);
const { isCacheableAsset, isNavigation, isCacheableResponse } = ctx.module.exports;
const u = (p) => new URL('https://app.test' + p);
const res = (o = {}) => ({ status: 200, type: 'basic', headers: new Headers(o.h || {}) , ...o.r });

test('sw: only static asset paths are cacheable, GET same-origin, no query', () => {
    assert.equal(isCacheableAsset(u('/build/assets/app-abc123.js'), 'GET', true), true);
    assert.equal(isCacheableAsset(u('/build/assets/app-abc123.css'), 'GET', true), true);
    assert.equal(isCacheableAsset(u('/icons/icon-192.png'), 'GET', true), true);
    for (const p of ['/', '/patient/dashboard', '/receptionist/queue', '/patient/records', '/prescriptions/1', '/consultations/1/video/signals', '/patient/assistant/messages', '/build/manifest.json', '/storage/documents/x.pdf', '/build/assets/../../.env', '/build/assets/app.js.map/x', '/login'])
        assert.equal(isCacheableAsset(u(p), 'GET', true), false, p);
    assert.equal(isCacheableAsset(u('/build/assets/app-abc.js?x=1'), 'GET', true), false);
    assert.equal(isCacheableAsset(u('/build/assets/app-abc.js'), 'POST', true), false);
    assert.equal(isCacheableAsset(u('/build/assets/app-abc.js'), 'GET', false), false);
});

test('sw: navigations are recognised so they are never cached', () => {
    assert.equal(isNavigation('navigate', 'GET'), true);
    assert.equal(isNavigation('navigate', 'POST'), false);
    assert.equal(isNavigation('cors', 'GET'), false);
});

test('sw: only plain 200 same-origin responses without private/no-store/cookies are stored', () => {
    assert.equal(isCacheableResponse(res()), true);
    assert.equal(isCacheableResponse(res({ r: { status: 404 } })), false);
    assert.equal(isCacheableResponse(res({ r: { type: 'opaque' } })), false);
    assert.equal(isCacheableResponse(res({ h: { 'Cache-Control': 'no-store, private' } })), false);
    assert.equal(isCacheableResponse(res({ h: { 'Cache-Control': 'private' } })), false);
    assert.equal(isCacheableResponse(res({ h: { 'Set-Cookie': 'a=b' } })), false);
    assert.equal(isCacheableResponse(null), false);
});
