// Milestone 11 PWA glue: register the service worker, show offline / update banners, clear cached static files on logout.
// The worker caches only static assets and the offline page (see public/sw.js); nothing personal is stored.
function banner(id, text, actionText, onAction) {
    let el = document.getElementById(id);
    if (!el) {
        el = document.createElement('div');
        el.id = id; el.setAttribute('role', 'status');
        el.className = 'alert alert-warning mb-0 rounded-0 text-center py-2 small';
        const span = document.createElement('span'); span.className = 'cc-banner-text'; el.append(span);
        if (actionText) { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm btn-primary ms-2'; b.textContent = actionText; b.addEventListener('click', onAction); el.append(b); }
        document.body.prepend(el);
    }
    el.querySelector('.cc-banner-text').textContent = text;
    el.hidden = false;
    return el;
}

function init() {
    const meta = document.getElementById('cc-pwa');
    if (!meta) return;
    const t = meta.dataset;

    const sync = () => {
        const off = document.getElementById('cc-offline-banner');
        if (navigator.onLine) { if (off) off.hidden = true; } else banner('cc-offline-banner', t.offline);
    };
    window.addEventListener('online', sync); window.addEventListener('offline', sync); sync();

    document.querySelectorAll('form[action$="/logout"]').forEach((f) => f.addEventListener('submit', () => {
        if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage('CLEAR_STATIC');
    }));

    if (!('serviceWorker' in navigator) || !(window.isSecureContext)) return;
    navigator.serviceWorker.register('/sw.js', { scope: '/' }).then((reg) => {
        const offer = (worker) => banner('cc-update-banner', t.update, t.reload, () => { worker.postMessage('SKIP_WAITING'); });
        if (reg.waiting && navigator.serviceWorker.controller) offer(reg.waiting);
        reg.addEventListener('updatefound', () => {
            const w = reg.installing; if (!w) return;
            w.addEventListener('statechange', () => { if (w.state === 'installed' && navigator.serviceWorker.controller) offer(w); });
        });
    }).catch(() => { /* unsupported or blocked: the app works normally without it */ });
    let reloaded = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => { if (reloaded) return; reloaded = true; location.reload(); });
}

if (typeof document !== 'undefined') document.addEventListener('DOMContentLoaded', init);
