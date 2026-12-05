// Single theme implementation. The preference ('light' | 'dark' | 'auto') is resolved to a concrete theme
// and applied as data-bs-theme on <html>.
//
//  - Signed-in users ("account mode"): the server renders <html data-theme-pref="…" data-theme-url="…">
//    from the user's own row, and a switch is saved to that account via POST. Nothing is kept in
//    localStorage, so two accounts in one browser can never leak a theme to each other.
//  - Guests: the preference lives in localStorage (key cc-theme).
//
// A tiny inline script in the layout applies the theme before first paint (no flash); keep it in sync.
const KEY = 'cc-theme';
const root = document.documentElement;
const media = window.matchMedia('(prefers-color-scheme: dark)');
const accountUrl = () => root.dataset.themeUrl || '';
const isAccount = () => root.hasAttribute('data-theme-pref') && accountUrl() !== '';

const read = () => {
    if (isAccount()) return root.dataset.themePref || 'auto';
    try { return localStorage.getItem(KEY) || 'auto'; } catch { return 'auto'; }
};
const resolve = (pref) => (pref === 'auto' ? (media.matches ? 'dark' : 'light') : pref);

export function applyTheme(pref) {
    root.setAttribute('data-bs-theme', resolve(pref));
    document.querySelectorAll('[data-theme-choice]').forEach((el) => {
        const active = el.dataset.themeChoice === pref;
        el.classList.toggle('active', active);
        el.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    const icon = document.querySelector('[data-theme-icon]');
    if (icon) {
        icon.className = 'bi ' + (pref === 'auto' ? 'bi-circle-half' : resolve(pref) === 'dark' ? 'bi-moon-stars-fill' : 'bi-sun-fill');
    }
}

async function saveToAccount(pref) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    try {
        await fetch(accountUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ theme: pref }),
        });
    } catch { /* offline: the theme still switches for this page; it is saved on the next successful change */ }
}

export function initTheme() {
    applyTheme(read());
    document.querySelectorAll('[data-theme-choice]').forEach((el) => {
        el.addEventListener('click', () => {
            const pref = el.dataset.themeChoice;
            if (isAccount()) {
                root.dataset.themePref = pref;
                saveToAccount(pref);
            } else {
                try { localStorage.setItem(KEY, pref); } catch { /* storage unavailable: still switch for this page */ }
            }
            applyTheme(pref);
        });
    });
    media.addEventListener('change', () => { if (read() === 'auto') applyTheme('auto'); });
}
