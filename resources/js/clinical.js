// Prescription medicine typeahead (progressive enhancement: the field works as plain text without JS).
// Picking a catalogue entry sets the hidden medicine_id so the server can run the interaction check; typing anything
// else clears it. Server-supplied text is only ever inserted with textContent / Option, never as HTML.

const debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

export function initMedicineSearch(root = document, fetchImpl = (...a) => fetch(...a)) {
    const input = root.querySelector('[data-medicine-search]');
    if (!input) return null;
    const form = input.closest('form');
    const hidden = form.querySelector('[data-medicine-id]');
    const list = root.getElementById ? root.getElementById(input.getAttribute('list')) : root.querySelector('#' + input.getAttribute('list'));
    let options = new Map();   // label -> id
    let seq = 0;

    const labelOf = (m) => (m.generic_name && m.generic_name.toLowerCase() !== m.name.toLowerCase() ? `${m.name} (${m.generic_name})` : m.name);

    const search = debounce(async () => {
        const q = input.value.trim();
        const mine = ++seq;
        if (q.length < 2) { list.replaceChildren(); options = new Map(); return; }
        try {
            const res = await fetchImpl(`${input.dataset.medicineSearch}?${new URLSearchParams({ q })}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok || mine !== seq) return;
            const rows = await res.json();
            options = new Map(rows.map((m) => [m.name, m.id]));
            list.replaceChildren(...rows.map((m) => { const o = document.createElement('option'); o.value = m.name; o.textContent = labelOf(m); return o; }));
        } catch { /* typeahead is optional: free text still works */ }
    });

    input.addEventListener('input', () => {
        hidden.value = options.has(input.value) ? String(options.get(input.value)) : '';
        search();
    });
    input.addEventListener('change', () => { hidden.value = options.has(input.value) ? String(options.get(input.value)) : ''; });
    return { input, hidden, list };
}

document.addEventListener('DOMContentLoaded', () => initMedicineSearch());

// MARK AS COMPLETE: the button lives outside the note form (form="consult-form"), so the generic data-loading handler does not cover it.
// Disable it after the first click; the server also refuses a second completion.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-complete-consultation]').forEach((btn) => {
        btn.form?.addEventListener('submit', (e) => { if (e.submitter === btn) setTimeout(() => { btn.disabled = true; }, 0); });
    });
});
