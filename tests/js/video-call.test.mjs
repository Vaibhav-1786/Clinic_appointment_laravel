import { test } from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

const dom = new JSDOM('<!doctype html><html><body></body></html>');
globalThis.document = dom.window.document;
globalThis.window = dom.window;

const { shouldOffer, nextCursor, isTerminalState } = await import('../../resources/js/video-call.js');

test('video: only the doctor offers, once, when the patient is present', () => {
    assert.equal(shouldOffer('doctor', true, false), true);
    assert.equal(shouldOffer('doctor', true, true), false);
    assert.equal(shouldOffer('doctor', false, false), false);
    assert.equal(shouldOffer('patient', true, false), false);
    assert.equal(shouldOffer('doctor', 'yes', false), false);
});

test('video: cursor only moves forward and ignores malformed ids', () => {
    assert.equal(nextCursor(5, [{ id: 7 }, { id: 6 }]), 7);
    assert.equal(nextCursor(5, [{ id: 3 }, { id: 'x' }, {}]), 5);
    assert.equal(nextCursor(0, []), 0);
});

test('video: terminal states stop polling', () => {
    for (const s of ['ended', 'too_late', 'forbidden', 'not_online', 'appointment_not_open']) assert.equal(isTerminalState(s), true);
    for (const s of ['ready', 'too_early', 'not_joined']) assert.equal(isTerminalState(s), false);
});
