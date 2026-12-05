// Receptionist phone / in-person booking screen: patient search, family choice, doctor look-up, submit gating.
// Server-supplied names are only ever inserted with textContent.

const $ = (sel, root = document) => root.querySelector(sel);
const debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

async function getJson(url, params = {}) {
    const res = await fetch(url + (Object.keys(params).length ? '?' + new URLSearchParams(params) : ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (res.status === 429) throw new Error('Too many searches. Please wait a moment.');
    if (res.status === 422) throw new Error((await res.json()).message || 'Please check your search.');
    if (!res.ok) throw new Error('Could not load data. Please try again.');
    return res.json();
}

export function initPhoneBooking() {
    const form = $('[data-phone-booking]');
    if (!form) return;
    const hidden = $('#patient_id', form), q = $('#patient_q', form), results = $('[data-patient-results]', form);
    const status = $('[data-patient-status]', form), picker = $('[data-patient-picker]', form), chosen = $('[data-patient-selected]', form);
    const famWrap = $('[data-family-wrap]', form), famSel = $('#family_member_id', form);
    const submit = $('[data-phone-submit]', form), time = $('[data-slot-time]', form);
    const hint = status.textContent;
    let seq = 0;

    const sync = () => { submit.disabled = !(hidden.value && time.value); };
    time.addEventListener('change', sync);

    async function loadFamily(id) {
        famSel.replaceChildren(new Option('The patient themselves', ''));
        famWrap.classList.add('d-none');
        try {
            const rows = await getJson(form.dataset.familyUrlTemplate.replace(/\/0\/family$/, `/${id}/family`));
            rows.forEach((r) => famSel.append(new Option(`${r.full_name} (${r.relationship})`, r.id)));
            famWrap.classList.toggle('d-none', rows.length === 0);
        } catch { /* family is optional: the booking can still be made for the patient */ }
    }

    function choose(id, name, code) {
        hidden.value = id;
        $('[data-selected-name]', chosen).textContent = name;
        $('[data-selected-code]', chosen).textContent = code ? `(${code})` : '';
        chosen.classList.remove('d-none'); chosen.classList.add('d-flex');
        picker.classList.add('d-none');
        results.replaceChildren();
        loadFamily(id);
        sync();
    }

    $('[data-patient-clear]', form).addEventListener('click', () => {
        hidden.value = '';
        chosen.classList.add('d-none'); chosen.classList.remove('d-flex');
        picker.classList.remove('d-none');
        famWrap.classList.add('d-none');
        q.value = ''; q.focus();
        sync();
    });

    const search = debounce(async () => {
        const term = q.value.trim();
        results.replaceChildren();
        if (term.length < 3) { status.textContent = hint; return; }
        const mine = ++seq;
        status.textContent = 'Searching...';
        try {
            const rows = await getJson(form.dataset.searchUrl, { q: term });
            if (mine !== seq) return;
            status.textContent = rows.length ? `${rows.length} match(es). Choose one:` : 'No patient found. You can register a new patient on the right.';
            rows.forEach((r) => {
                const b = Object.assign(document.createElement('button'), { type: 'button', className: 'list-group-item list-group-item-action cc-patient-hit' });
                const strong = document.createElement('strong');
                strong.textContent = r.full_name;
                const meta = document.createElement('span');
                meta.className = 'text-body-secondary small ms-2';
                meta.textContent = `${r.patient_code} · phone ${r.phone}${r.birth_year ? ' · born ' + r.birth_year : ''}`;
                b.append(strong, meta);
                b.addEventListener('click', () => choose(r.id, r.full_name, r.patient_code));
                results.append(b);
            });
        } catch (e) {
            if (mine === seq) status.textContent = e.message;
        }
    });
    q.addEventListener('input', search);

    // Doctors of THIS clinic within the receptionist's scope (the server enforces both again).
    const doctor = $('#doctor_id', form);
    (async () => {
        try {
            const rows = await getJson(form.dataset.doctorsUrl, { clinic_id: form.dataset.clinicId });
            doctor.replaceChildren(new Option(rows.length ? 'Select a doctor' : 'No doctors available to you', ''));
            rows.forEach((r) => doctor.append(new Option(r.full_name + (r.specialization ? ' - ' + r.specialization : ''), r.id, false, String(r.id) === doctor.dataset.selected)));
            if (doctor.value) doctor.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (e) { $('[data-lookup-status]', form).textContent = e.message; }
    })();

    if (form.dataset.selectedId) choose(form.dataset.selectedId, form.dataset.selectedName, form.dataset.selectedCode);
    else if (hidden.value) { choose(hidden.value, 'Selected patient', ''); }
    sync();
}

document.addEventListener('DOMContentLoaded', initPhoneBooking);
