// Consultation dictation (progressive enhancement). Uses the BROWSER's speech-recognition API (Web Speech API).
// ClinicConnect never receives, records or stores audio: this file never opens a MediaRecorder, never uploads anything and has no
// network code at all. The recognised text is inserted into the chosen note field as ordinary, editable text; it is only saved when
// the doctor presses "Save draft", and a note is never signed automatically. Without JS or support, the fields are plain textareas.

export const LANGS = { en: 'en-IN', hi: 'hi-IN', gu: 'gu-IN' };

export function languageFor(locale) {
    return LANGS[String(locale || 'en').slice(0, 2).toLowerCase()] || 'en-IN';
}

export function recognitionCtor(win) {
    return (win && (win.SpeechRecognition || win.webkitSpeechRecognition)) || null;
}

/** Maps a SpeechRecognition error code to a state + user-safe message. */
export function describeError(code) {
    switch (code) {
        case 'not-allowed':
        case 'service-not-allowed':
            return { state: 'denied', message: 'Microphone access was blocked. Allow the microphone for this site in your browser settings, or type the note instead.' };
        case 'audio-capture':
            return { state: 'error', message: 'No microphone was found. Connect one, or type the note instead.' };
        case 'network':
            return { state: 'error', message: 'The browser\'s speech service could not be reached. Check your connection, or type the note instead.' };
        case 'no-speech':
            return { state: 'idle-warning', message: 'No speech was detected. Try again closer to the microphone.' };
        case 'language-not-supported':
            return { state: 'error', message: 'This browser cannot recognise the selected language. Type the note instead.' };
        case 'aborted':
            return { state: 'stopped', message: '' };
        default:
            return { state: 'error', message: 'Speech recognition stopped because of an error. Type the note instead.' };
    }
}

/**
 * Pure state machine around a recognition constructor (injected, so it is testable without a browser).
 * States: idle | listening | paused | stopped | denied | unsupported | error
 * "Pause" ends the current recognition session and keeps the doctor's place; "resume" starts a new one (the API has no native pause).
 */
export function createDictation({ Recognition, lang = 'en-IN', onFinal = () => {}, onInterim = () => {}, onState = () => {} }) {
    let state = Recognition ? 'idle' : 'unsupported';
    let rec = null;
    let wantListening = false;

    const set = (s, message = '') => { state = s; onState(s, message); };

    function build() {
        const r = new Recognition();
        r.lang = lang;
        r.continuous = true;
        r.interimResults = true;
        r.onresult = (e) => {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const res = e.results[i];
                const text = (res[0] && res[0].transcript) || '';
                if (res.isFinal) onFinal(text.trim()); else interim += text;
            }
            onInterim(interim.trim());
        };
        r.onerror = (e) => {
            const d = describeError(e && e.error);
            if (d.state === 'idle-warning') { onState(state, d.message); return; }
            wantListening = false;
            set(d.state, d.message);
        };
        r.onend = () => {
            onInterim('');
            if (wantListening && state === 'listening') {      // browsers end sessions on silence: continue while the doctor still wants to dictate
                try { r.start(); } catch { set('stopped'); }
                return;
            }
            if (state === 'listening') set('stopped');
        };
        return r;
    }

    function begin() {
        if (!Recognition) { set('unsupported', 'Voice dictation is not supported in this browser. Please type the note.'); return false; }
        if (state === 'listening') return true;
        try {
            rec = build();
            wantListening = true;
            set('listening', 'Listening… speak now.');
            rec.start();
            return true;
        } catch {
            wantListening = false;
            set('error', 'Could not start the microphone. Type the note instead.');
            return false;
        }
    }

    function halt(next, message) {
        wantListening = false;
        const r = rec;
        rec = null;
        set(next, message);
        if (r) { try { r.stop(); } catch { /* already stopped */ } }
    }

    return {
        get state() { return state; },
        start: begin,
        pause: () => { if (state === 'listening') halt('paused', 'Paused. Press Resume to continue.'); },
        resume: () => { if (state === 'paused') begin(); },
        stop: () => { if (state === 'listening' || state === 'paused') halt('stopped', 'Stopped. Review and edit the text, then save the draft.'); },
    };
}

/** Appends recognised text to a textarea (never replaces what the doctor already wrote) and notifies listeners. */
export function appendText(el, text) {
    if (!text) return;
    const sep = el.value && !/\s$/.test(el.value) ? ' ' : '';
    el.value = el.value + sep + text;
    el.dispatchEvent(new Event('input', { bubbles: true }));
}

export function initDictation(root = document, win = (typeof window !== 'undefined' ? window : undefined)) {
    const box = root.querySelector('[data-dictation]');
    if (!box) return null;
    const q = (s) => box.querySelector(s);
    const ack = q('[data-dictation-ack]'), target = q('[data-dictation-target]'), status = q('[data-dictation-status]'), preview = q('[data-dictation-preview]');
    const flag = box.closest('form') ? box.closest('form').querySelector('[data-dictation-flag]') : null;
    const btn = { start: q('[data-dictation-start]'), pause: q('[data-dictation-pause]'), resume: q('[data-dictation-resume]'), stop: q('[data-dictation-stop]') };
    const Ctor = recognitionCtor(win);
    const unsupported = q('[data-dictation-unsupported]');
    const controls = q('[data-dictation-controls]');

    const dict = createDictation({
        Recognition: Ctor,
        lang: languageFor(box.dataset.locale),
        onFinal: (text) => {
            const el = root.getElementById ? root.getElementById(target.value) : root.querySelector('#' + target.value);
            if (el && text) { appendText(el, text); if (flag) flag.value = '1'; }
        },
        onInterim: (t) => { if (preview) preview.textContent = t; },
        onState: (s, message) => {
            if (status) { status.textContent = message || ({ idle: 'Ready.', listening: 'Listening…', paused: 'Paused.', stopped: 'Stopped.' }[s] || ''); status.dataset.state = s; }
            const live = s === 'listening';
            if (btn.start) btn.start.disabled = live || !(ack && ack.checked);
            if (btn.pause) btn.pause.disabled = !live;
            if (btn.resume) btn.resume.disabled = s !== 'paused';
            if (btn.stop) btn.stop.disabled = !(live || s === 'paused');
            if (box) box.dataset.dictationState = s;
        },
    });

    if (!Ctor) {
        if (unsupported) unsupported.hidden = false;
        if (controls) controls.hidden = true;
        if (status) status.textContent = 'Voice dictation is not supported in this browser. Please type the note.';
        box.dataset.dictationState = 'unsupported';
        return dict;
    }
    if (ack) ack.addEventListener('change', () => { if (btn.start) btn.start.disabled = !ack.checked || dict.state === 'listening'; });
    if (btn.start) btn.start.addEventListener('click', () => dict.start());
    if (btn.pause) btn.pause.addEventListener('click', () => dict.pause());
    if (btn.resume) btn.resume.addEventListener('click', () => dict.resume());
    if (btn.stop) btn.stop.addEventListener('click', () => dict.stop());
    // Leaving the page or saving must never leave the microphone open.
    box.closest('form')?.addEventListener('submit', () => dict.stop());
    win && win.addEventListener && win.addEventListener('pagehide', () => dict.stop());
    if (btn.start) btn.start.disabled = true;
    if (btn.pause) btn.pause.disabled = true;
    if (btn.resume) btn.resume.disabled = true;
    if (btn.stop) btn.stop.disabled = true;

    return dict;
}

if (typeof document !== 'undefined') {
    const boot = () => initDictation(document, window);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
}
