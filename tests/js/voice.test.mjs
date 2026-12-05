import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

async function boot(html = '') {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { url: 'http://localhost/' });
    Object.assign(globalThis, { window: dom.window, document: dom.window.document });
    const mod = await import(`../../resources/js/voice.js?${Math.random()}`);
    return { w: dom.window, mod };
}

const FORM = `<form data-voice-recorder>
  <button type="button" data-voice-start>Start</button><button type="button" data-voice-stop disabled>Stop</button>
  <p data-voice-status></p><input type="file" name="audio"><input type="hidden" name="duration" value="1"></form>`;

test('formatDuration renders m:ss and never negative or NaN', async () => {
    const { mod } = await boot();
    assert.equal(mod.formatDuration(0), '0:00');
    assert.equal(mod.formatDuration(65), '1:05');
    assert.equal(mod.formatDuration(599.9), '9:59');
    assert.equal(mod.formatDuration(-4), '0:00');
    assert.equal(mod.formatDuration('abc'), '0:00');
});

test('pickMimeType returns the first supported type or null when recording is unavailable', async () => {
    const { mod } = await boot();
    assert.equal(mod.pickMimeType(undefined), null);
    assert.equal(mod.pickMimeType({}), null);
    assert.equal(mod.pickMimeType({ isTypeSupported: () => false }), null);
    assert.equal(mod.pickMimeType({ isTypeSupported: (t) => t === 'audio/ogg;codecs=opus' }), 'audio/ogg;codecs=opus');
    assert.equal(mod.pickMimeType({ isTypeSupported: () => true }), 'audio/webm;codecs=opus');
});

test('permissionMessage gives plain-language guidance and mentions the upload fallback', async () => {
    const { mod } = await boot();
    assert.match(mod.permissionMessage({ name: 'NotAllowedError' }), /blocked.*upload/i);
    assert.match(mod.permissionMessage({ name: 'NotFoundError' }), /No microphone/);
    assert.match(mod.permissionMessage(new Error('x')), /upload an audio file/);
    assert.match(mod.permissionMessage(null), /upload an audio file/);
});

test('without MediaRecorder the record buttons are hidden and the upload fallback is explained', async () => {
    const { w, mod } = await boot(FORM);
    const root = w.document.querySelector('[data-voice-recorder]');
    const r = mod.initVoiceRecorder(root, { MediaRecorder: undefined, navigator: {} });
    assert.equal(r.supported, false);
    assert.equal(root.querySelector('[data-voice-start]').hidden, true);
    assert.match(root.querySelector('[data-voice-status]').textContent, /not supported.*upload|upload/i);
});

test('recording never starts without a click, and a blocked microphone shows a message instead of recording', async () => {
    const { w, mod } = await boot(FORM);
    const root = w.document.querySelector('[data-voice-recorder]');
    let asked = 0;
    class FakeRecorder { static isTypeSupported() { return true; } }
    const env = { MediaRecorder: FakeRecorder, navigator: { mediaDevices: { getUserMedia: async () => { asked += 1; throw Object.assign(new Error('no'), { name: 'NotAllowedError' }); } } } };
    const r = mod.initVoiceRecorder(root, env);
    assert.equal(r.supported, true);
    assert.equal(asked, 0, 'microphone must not be requested on load');
    root.querySelector('[data-voice-start]').click();
    await new Promise((res) => setTimeout(res, 0));
    assert.equal(asked, 1);
    assert.match(root.querySelector('[data-voice-status]').textContent, /blocked/i);
    assert.equal(root.classList.contains('is-recording'), false);
});

test('while recording the indicator class is set, and stopping fills the file and duration fields', async () => {
    const { w, mod } = await boot(FORM);
    const root = w.document.querySelector('[data-voice-recorder]');
    let stopped = 0;
    class FakeRecorder {
        static isTypeSupported() { return true; }
        constructor() { this.state = 'inactive'; }
        start() { this.state = 'recording'; this.ondataavailable({ data: { size: 4 } }); }
        stop() { this.state = 'inactive'; stopped += 1; this.onstop(); }
    }
    class FakeFile { constructor(chunks, name, opts) { this.name = name; this.type = opts.type; } }
    const items = [];
    class FakeTransfer { constructor() { this.items = { add: (f) => items.push(f) }; this.files = items; } }
    const env = { MediaRecorder: FakeRecorder, File: FakeFile, DataTransfer: FakeTransfer, navigator: { mediaDevices: { getUserMedia: async () => ({ getTracks: () => [{ stop() {} }] }) } } };
    mod.initVoiceRecorder(root, env);
    const input = root.querySelector('input[type=file]');
    Object.defineProperty(input, 'files', { configurable: true, writable: true, value: [] });

    root.querySelector('[data-voice-start]').click();
    await new Promise((res) => setTimeout(res, 0));
    assert.equal(root.classList.contains('is-recording'), true);
    assert.equal(root.querySelector('[data-voice-stop]').disabled, false);
    assert.match(root.querySelector('[data-voice-status]').textContent, /Recording/);

    root.querySelector('[data-voice-stop]').click();
    assert.equal(stopped, 1);
    assert.equal(root.classList.contains('is-recording'), false);
    assert.equal(items.length, 1);
    assert.equal(items[0].type, 'audio/webm');
    assert.match(items[0].name, /\.webm$/);
    assert.ok(Number(root.querySelector('input[name=duration]').value) >= 1);
    assert.match(root.querySelector('[data-voice-status]').textContent, /Review, then press Send/);
});
