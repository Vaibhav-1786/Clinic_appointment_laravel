import * as bootstrap from 'bootstrap';
import { initTheme } from './theme';
import { initSidebar } from './sidebar';
import './appointments';
import './phone-booking';
import './clinical';
import './billing';
import './opd';
import './voice';
import './dictation';
import './video-call';
import './pwa';

window.bootstrap = bootstrap;

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initSidebar();

    // Language selector: submit when the choice changes (the visible button remains for no-JS use).
    document.querySelectorAll('form[data-locale-form] select').forEach((sel) => {
        sel.addEventListener('change', () => sel.form.submit());
    });

    // GET filter selects that apply immediately: <select data-autosubmit> inside a form.
    document.querySelectorAll('select[data-autosubmit]').forEach((sel) => {
        sel.addEventListener('change', () => sel.form.submit());
    });

    // Landing page "Installable on your phone": trigger the browser's install prompt when it offers one, otherwise show the hint.
    let installPrompt = null;
    window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installPrompt = e; });
    document.querySelectorAll('[data-pwa-install]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (installPrompt) { installPrompt.prompt(); installPrompt = null; return; }
            const hint = document.getElementById(btn.dataset.pwaInstall);
            if (hint) hint.hidden = !hint.hidden;
        });
    });

    // Confirmation dialog for destructive actions: <form data-confirm="Are you sure?">
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (!window.confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // Disable submit buttons after first submit (prevents double-posts) and show a spinner.
    document.querySelectorAll('form[data-loading]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('[type=submit]');
            if (btn && !form.dataset.confirm) {
                btn.disabled = true;
                btn.insertAdjacentHTML('afterbegin', '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>');
            }
        });
    });
});

// ---- Registration: state -> city cascading selects (progressive enhancement; Area is free text) --------
async function fillSelect(select, url, params, placeholder, selected) {
    select.innerHTML = '';
    select.append(new Option(placeholder, ''));
    if (!params) return;
    select.disabled = true;
    try {
        const res = await fetch(url + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error('lookup failed');
        (await res.json()).forEach((row) => select.append(new Option(row.name, row.id, false, String(row.id) === String(selected))));
    } catch {
        select.append(new Option('Could not load options', ''));
    } finally {
        select.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const state = document.getElementById('state_id');
    const city = document.getElementById('city_id');
    if (!state || !city || !state.dataset.citiesUrl) return;

    // Area is a free-text input now: only State -> City is cascaded.
    const loadCities = (selectedCity) => fillSelect(city, state.dataset.citiesUrl, state.value ? { state_id: state.value } : null, 'Select city', selectedCity);

    state.addEventListener('change', () => loadCities(null));
    if (state.value) loadCities(city.dataset.selected);
});

// ---- Clinic search filters: state -> city cascading selects (Area is a text filter) --------------------------
// Unlike the registration form above, the city/state/area selects here are already rendered
// server-side from the current filters, so on load we only need to *enable* the next select;
// AJAX only kicks in once the user changes state/city.
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-clinic-filters]');
    if (!form) return;

    const state = form.querySelector('#state_id');
    const city = form.querySelector('#city_id');
    if (!state || !city || !form.dataset.citiesUrl) return;

    const loadCities = (selectedCity) => fillSelect(city, form.dataset.citiesUrl, state.value ? { state_id: state.value } : null, 'All cities', selectedCity);

    state.addEventListener('change', () => loadCities(null));
});

// ---- Google Sign-In (callback mode, so the normal CSRF header is sent with fetch) ------------
window.addEventListener('load', () => {
    const holder = document.getElementById('google-signin');
    if (!holder) return;
    const errorBox = document.getElementById('google-error');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

    const init = () => {
        if (!window.google?.accounts?.id) return false;
        window.google.accounts.id.initialize({
            client_id: holder.dataset.clientId,
            callback: async ({ credential }) => {
                errorBox.textContent = '';
                try {
                    const res = await fetch(holder.dataset.endpoint, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ credential }),
                    });
                    const data = await res.json();
                    if (res.ok && data.redirect) { window.location.assign(data.redirect); return; }
                    errorBox.textContent = data.error || 'Google sign-in failed.';
                } catch {
                    errorBox.textContent = 'Google sign-in is unavailable right now.';
                }
            },
        });
        window.google.accounts.id.renderButton(holder, { theme: 'outline', size: 'large', text: 'continue_with' });
        return true;
    };
    let tries = 0;
    const timer = setInterval(() => { if (init() || ++tries > 40) clearInterval(timer); }, 250);
});
