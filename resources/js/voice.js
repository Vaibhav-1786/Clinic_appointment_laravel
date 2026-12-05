// Milestone 10: voice messages. Recording only ever starts from an explicit click and a visible "Recording" indicator is shown while active.
// No speech-to-text: audio is recorded/uploaded and stored privately; nothing is sent to any third party.

export const PREFERRED_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];

/** "m:ss" for a whole number of seconds (never negative, never NaN). */
export function formatDuration(totalSeconds) {
    const s = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/** First recording MIME type the browser supports, or null when recording is not available (caller shows the upload fallback). */
export function pickMimeType(MediaRecorderImpl) {
    if (!MediaRecorderImpl || typeof MediaRecorderImpl.isTypeSupported !== 'function') return null;
    return PREFERRED_TYPES.find((t) => MediaRecorderImpl.isTypeSupported(t)) ?? null;
}

/** Plain-language message for a getUserMedia failure. */
export function permissionMessage(error) {
    const name = error && error.name;
    if (name === 'NotAllowedError' || name === 'SecurityError') return 'Microphone access was blocked. Allow it in your browser settings, or upload an audio file instead.';
    if (name === 'NotFoundError' || name === 'OverconstrainedError') return 'No microphone was found. You can upload an audio file instead.';
    return 'Recording is not available right now. You can upload an audio file instead.';
}

export function initVoiceRecorder(root, env = window) {
    const start = root.querySelector('[data-voice-start]');
    const stop = root.querySelector('[data-voice-stop]');
    const status = root.querySelector('[data-voice-status]');
    const fileInput = root.querySelector('input[type=file][name=audio]');
    const duration = root.querySelector('input[name=duration]');
    const mime = pickMimeType(env.MediaRecorder);
    if (!start || !stop || !fileInput || !duration) return null;
    if (!mime || !env.navigator || !env.navigator.mediaDevices) {
        start.hidden = true;
        stop.hidden = true;
        status.textContent = 'Recording is not supported in this browser. Choose an audio file to upload.';
        return { supported: false };
    }
    let recorder = null;
    let chunks = [];
    let startedAt = 0;
    let timer = null;

    const tick = () => { status.textContent = `Recording… ${formatDuration((Date.now() - startedAt) / 1000)}`; };
    start.addEventListener('click', async () => {
        try {
            const stream = await env.navigator.mediaDevices.getUserMedia({ audio: true });
            chunks = [];
            recorder = new env.MediaRecorder(stream, { mimeType: mime });
            recorder.ondataavailable = (e) => { if (e.data && e.data.size) chunks.push(e.data); };
            recorder.onstop = () => {
                stream.getTracks().forEach((t) => t.stop());
                clearInterval(timer);
                const secs = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
                const ext = mime.startsWith('audio/ogg') ? 'ogg' : mime.startsWith('audio/mp4') ? 'm4a' : 'webm';
                const file = new env.File(chunks, `recording.${ext}`, { type: mime.split(';')[0] });
                const dt = new env.DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
                duration.value = String(secs);
                status.textContent = `Recorded ${formatDuration(secs)}. Review, then press Send.`;
                root.classList.remove('is-recording');
                start.disabled = false;
                stop.disabled = true;
            };
            recorder.start();
            startedAt = Date.now();
            timer = setInterval(tick, 500);
            tick();
            root.classList.add('is-recording');
            start.disabled = true;
            stop.disabled = false;
        } catch (e) {
            status.textContent = permissionMessage(e);
        }
    });
    stop.addEventListener('click', () => { if (recorder && recorder.state !== 'inactive') recorder.stop(); });

    // Uploaded files: read the duration from the audio itself so the form never relies on a typed number.
    fileInput.addEventListener('change', () => {
        const f = fileInput.files && fileInput.files[0];
        if (!f || !env.URL || !env.Audio) return;
        const a = new env.Audio();
        a.preload = 'metadata';
        a.onloadedmetadata = () => { if (Number.isFinite(a.duration)) duration.value = String(Math.max(1, Math.round(a.duration))); };
        a.src = env.URL.createObjectURL(f);
    });

    return { supported: true, mime };
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-voice-recorder]').forEach((el) => initVoiceRecorder(el));
});
