import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

async function boot(html = '') {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { url: 'http://localhost/' });
    Object.assign(globalThis, { window: dom.window, document: dom.window.document, Event: dom.window.Event });
    const mod = await import(`../../resources/js/dictation.js?${Math.random()}`);
    return { w: dom.window, mod };
}

/** A fake SpeechRecognition that records calls and lets the test fire events. */
function fakeRecognition() {
    const instances = [];
    class Fake {
        constructor() { this.started = 0; this.stopped = 0; instances.push(this); }
        start() { if (this.throwOnStart) throw new Error('busy'); this.started++; }
        stop() { this.stopped++; }
    }
    return { Fake, instances };
}
const result = (text, isFinal) => ({ resultIndex: 0, results: [Object.assign([{ transcript: text }], { isFinal })] });

test('languageFor maps app locales to recognition languages with an English fallback', async () => {
    const { mod } = await boot();
    assert.equal(mod.languageFor('hi'), 'hi-IN');
    assert.equal(mod.languageFor('gu_IN'), 'gu-IN');
    assert.equal(mod.languageFor('fr'), 'en-IN');
    assert.equal(mod.languageFor(undefined), 'en-IN');
});

test('describeError distinguishes permission denial, missing microphone, network and silence', async () => {
    const { mod } = await boot();
    assert.equal(mod.describeError('not-allowed').state, 'denied');
    assert.equal(mod.describeError('service-not-allowed').state, 'denied');
    assert.equal(mod.describeError('audio-capture').state, 'error');
    assert.match(mod.describeError('network').message, /could not be reached/);
    assert.equal(mod.describeError('no-speech').state, 'idle-warning');
    assert.equal(mod.describeError('weird').state, 'error');
});

test('unsupported browsers report unsupported and start() does not throw', async () => {
    const { mod } = await boot();
    const states = [];
    const d = mod.createDictation({ Recognition: null, onState: (s) => states.push(s) });
    assert.equal(d.state, 'unsupported');
    assert.equal(d.start(), false);
    assert.equal(states.at(-1), 'unsupported');
    assert.equal(mod.recognitionCtor({}), null);
});

test('start, pause, resume and stop drive the recogniser and the state machine', async () => {
    const { mod } = await boot();
    const { Fake, instances } = fakeRecognition();
    const states = [];
    const d = mod.createDictation({ Recognition: Fake, lang: 'hi-IN', onState: (s) => states.push(s) });
    assert.equal(d.start(), true);
    assert.equal(instances[0].lang, 'hi-IN');
    assert.equal(instances[0].continuous, true);
    assert.equal(d.state, 'listening');
    d.pause();
    assert.equal(d.state, 'paused');
    assert.equal(instances[0].stopped, 1);
    d.resume();
    assert.equal(d.state, 'listening');
    assert.equal(instances.length, 2);          // a fresh session (there is no native pause)
    d.stop();
    assert.equal(d.state, 'stopped');
    assert.deepEqual(states.filter((s, i) => s !== states[i - 1]), ['listening', 'paused', 'listening', 'stopped']);
});

test('final results go to onFinal, interim results only to onInterim', async () => {
    const { mod } = await boot();
    const { Fake, instances } = fakeRecognition();
    const finals = [], interims = [];
    const d = mod.createDictation({ Recognition: Fake, onFinal: (t) => finals.push(t), onInterim: (t) => interims.push(t) });
    d.start();
    instances[0].onresult(result('fever for th', false));
    instances[0].onresult(result('  fever for three days ', true));
    assert.deepEqual(finals, ['fever for three days']);
    assert.ok(interims.includes('fever for th'));
});

test('permission denial and engine errors stop dictation and surface a message', async () => {
    const { mod } = await boot();
    const { Fake, instances } = fakeRecognition();
    const seen = [];
    const d = mod.createDictation({ Recognition: Fake, onState: (s, m) => seen.push([s, m]) });
    d.start();
    instances[0].onerror({ error: 'not-allowed' });
    assert.equal(d.state, 'denied');
    assert.match(seen.at(-1)[1], /Microphone access was blocked/);
    instances[0].onend();
    assert.equal(d.state, 'denied');            // must not auto-restart after a denial
});

test('browser-ended sessions restart only while the doctor still wants to dictate', async () => {
    const { mod } = await boot();
    const { Fake, instances } = fakeRecognition();
    const d = mod.createDictation({ Recognition: Fake });
    d.start();
    instances[0].onend();
    assert.equal(instances[0].started, 2);      // silence timeout -> restarted
    d.stop();
    instances[0].onend();
    assert.equal(d.state, 'stopped');
    assert.equal(instances[0].started, 2);      // no restart after Stop
});

test('start failure (microphone busy) becomes an error state, not an exception', async () => {
    const { mod } = await boot();
    const { Fake } = fakeRecognition();
    Fake.prototype.start = () => { throw new Error('busy'); };
    const d = mod.createDictation({ Recognition: Fake });
    assert.equal(d.start(), false);
    assert.equal(d.state, 'error');
});

test('appendText appends to existing text, never replaces it, and fires input', async () => {
    const { mod, w } = await boot('<textarea id="t">Already typed</textarea>');
    const el = w.document.getElementById('t');
    let fired = 0;
    el.addEventListener('input', () => fired++);
    mod.appendText(el, 'and dictated');
    assert.equal(el.value, 'Already typed and dictated');
    mod.appendText(el, '');
    assert.equal(fired, 1);
});

const PANEL = `<form><input type="hidden" data-dictation-flag value="0">
<textarea id="n_plan"></textarea><textarea id="n_assessment">Existing</textarea>
<section data-dictation data-locale="en"><div data-dictation-controls>
<input type="checkbox" data-dictation-ack><select data-dictation-target><option value="n_assessment">A</option></select>
<button type="button" data-dictation-start>Start</button><button type="button" data-dictation-pause>P</button>
<button type="button" data-dictation-resume>R</button><button type="button" data-dictation-stop>S</button></div>
<p hidden data-dictation-unsupported>no</p><p data-dictation-status></p><p data-dictation-preview></p></section></form>`;

test('initDictation: Start stays disabled until the disclosure is acknowledged; text lands in the chosen field and sets the flag', async () => {
    const { mod, w } = await boot(PANEL);
    const { Fake, instances } = fakeRecognition();
    w.SpeechRecognition = Fake;
    mod.initDictation(w.document, w);
    const start = w.document.querySelector('[data-dictation-start]');
    assert.equal(start.disabled, true);
    const ack = w.document.querySelector('[data-dictation-ack]');
    ack.checked = true; ack.dispatchEvent(new w.Event('change'));
    assert.equal(start.disabled, false);
    start.click();
    assert.equal(w.document.querySelector('[data-dictation-status]').dataset.state, 'listening');
    instances[0].onresult(result('mild cough', true));
    assert.equal(w.document.getElementById('n_assessment').value, 'Existing mild cough');
    assert.equal(w.document.querySelector('[data-dictation-flag]').value, '1');
    w.document.querySelector('form').dispatchEvent(new w.Event('submit', { cancelable: true }));
    assert.equal(instances[0].stopped >= 1, true);   // the microphone is released on save
});

test('initDictation: unsupported browsers hide the controls and show the manual-entry message', async () => {
    const { mod, w } = await boot(PANEL);
    mod.initDictation(w.document, w);
    assert.equal(w.document.querySelector('[data-dictation-unsupported]').hidden, false);
    assert.equal(w.document.querySelector('[data-dictation-controls]').hidden, true);
    assert.match(w.document.querySelector('[data-dictation-status]').textContent, /not supported/);
    assert.equal(w.document.querySelector('[data-dictation-flag]').value, '0');
});

test('the dictation module contains no network or audio-capture code', async () => {
    const fs = await import('node:fs');
    const src = fs.readFileSync(new URL('../../resources/js/dictation.js', import.meta.url), 'utf8').split('\n').filter((l) => !l.trim().startsWith('//')).join('\n');
    for (const banned of ['fetch(', 'XMLHttpRequest', 'MediaRecorder', 'getUserMedia', 'sendBeacon', 'WebSocket', 'FormData']) {
        assert.equal(src.includes(banned), false, `${banned} must not appear`);
    }
});
