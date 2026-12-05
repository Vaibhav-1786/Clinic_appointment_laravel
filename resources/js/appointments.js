// Slot picker, booking-form look-ups and the shared cancel / reschedule dialogs.
// All text from the server is inserted with textContent (never innerHTML): no XSS through names or reasons.

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const debounce = (fn, ms = 250) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

async function getJson(url, params) {
    const res = await fetch(url + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (res.status === 429) throw new Error('Too many requests. Please wait a moment and try again.');
    if (res.status === 403) throw new Error('You do not have access to that.');
    if (res.status === 422) throw new Error((await res.json().catch(() => ({}))).message || 'Please check your selection.');
    if (!res.ok) throw new Error('Could not load data. Please try again.');
    return res.json();
}

function initSlotPicker(root) {
    const dateEl = $('[data-slot-date]', root);
    const list = $('[data-slot-list]', root);
    const status = $('[data-slot-status]', root);
    const timeEl = $('[data-slot-time]', root);
    const duration = $('[data-slot-duration]', root);
    const ids = () => ({
        doctor_id: root.dataset.doctorId || ($(root.dataset.doctorSelector)?.value ?? ''),
        clinic_id: root.dataset.clinicId || ($(root.dataset.clinicSelector)?.value ?? ''),
    });
    let seq = 0;

    const select = (time) => {
        timeEl.value = time;
        timeEl.dispatchEvent(new Event('change', { bubbles: true }));
    };

    async function load() {
        const { doctor_id, clinic_id } = ids();
        list.replaceChildren();
        duration.textContent = '';
        select('');
        if (!dateEl.value) { status.textContent = 'Choose a date to see available times.'; return; }
        if (!doctor_id || !clinic_id) { status.textContent = 'Choose a clinic and doctor first.'; return; }
        const mine = ++seq;
        status.innerHTML = '';
        const spin = document.createElement('span');
        spin.className = 'spinner-border spinner-border-sm me-2';
        spin.setAttribute('aria-hidden', 'true');
        status.append(spin, document.createTextNode('Loading available times...'));
        try {
            const data = await getJson(root.dataset.url, { doctor_id, clinic_id, date: dateEl.value });
            if (mine !== seq) return;                       // a newer request replaced this one
            duration.textContent = `(${data.duration_minutes} min each)`;
            const free = data.slots.filter((s) => s.available);
            if (data.slots.length === 0) status.textContent = 'No appointments are offered on this day (day off, leave, holiday, or past date). Try another date.';
            else if (free.length === 0) status.textContent = 'All times on this day are taken or have passed. Try another date, or join the waitlist.';
            else status.textContent = `${free.length} time(s) available. Pick one:`;
            data.slots.forEach((s, i) => {
                const id = `${root.id || 'slots'}_${i}_${Math.random().toString(36).slice(2, 7)}`;
                const input = Object.assign(document.createElement('input'), { type: 'radio', className: 'btn-check', name: `_slot_${id.split('_')[0]}`, id, autocomplete: 'off', disabled: !s.available });
                const label = Object.assign(document.createElement('label'), { className: 'btn btn-sm ' + (s.available ? 'btn-outline-primary' : 'btn-outline-secondary'), htmlFor: id });
                label.textContent = s.label + (s.available ? '' : s.reason === 'past' ? ' (passed)' : ' (taken)');
                input.addEventListener('change', () => select(s.start));
                list.append(input, label);
            });
        } catch (e) {
            if (mine !== seq) return;
            status.textContent = e.message;
            status.classList.add('text-danger');
            return;
        }
        status.classList.remove('text-danger');
    }

    dateEl.addEventListener('change', load);
    [root.dataset.doctorSelector, root.dataset.clinicSelector].filter(Boolean).forEach((sel) => $(sel)?.addEventListener('change', load));
    root._reloadSlots = load;
    if (dateEl.value) load();
}

function initBookingForm() {
    const form = $('[data-booking-form]');
    if (!form) return;
    const clinicSearch = $('#clinic_q', form), clinic = $('#clinic_id', form), doctor = $('#doctor_id', form);
    const hint = $('[data-lookup-status]', form);

    const loadClinics = async () => {
        try {
            const rows = await getJson(form.dataset.clinicsUrl, { q: clinicSearch.value });
            clinic.replaceChildren(new Option(rows.length ? 'Select a clinic' : 'No clinics found', ''));
            rows.forEach((r) => clinic.append(new Option(r.name, r.id, false, String(r.id) === clinic.dataset.selected)));
            hint.textContent = '';
        } catch (e) { hint.textContent = e.message; }
    };
    const loadDoctors = async () => {
        doctor.replaceChildren(new Option(clinic.value ? 'Loading...' : 'Select a clinic first', ''));
        if (!clinic.value) { showFee(); return; }
        try {
            const rows = await getJson(form.dataset.doctorsUrl, { clinic_id: clinic.value });
            doctor.replaceChildren(new Option(rows.length ? 'Select a doctor' : 'No doctors available at this clinic', ''));
            rows.forEach((r) => {
                const opt = new Option(r.full_name + (r.specialization ? ' - ' + r.specialization : '') + ' (' + (r.fee_label || 'Fee not available') + ')', r.id, false, String(r.id) === doctor.dataset.selected);
                opt.dataset.fee = r.fee_label || 'Fee not available';
                opt.dataset.doctor = r.full_name;
                doctor.append(opt);
            });
            doctor.dataset.selected = '';
        } catch (e) { hint.textContent = e.message; }
        showFee();
    };
    // Fee panel: names the clinic and doctor the fee belongs to. Text only (textContent), nothing from the server is parsed as HTML.
    const showFee = () => {
        const line = $('[data-fee-line]', form);
        if (!line) return;
        const opt = doctor.selectedOptions && doctor.selectedOptions[0];
        const clinicOpt = clinic.selectedOptions && clinic.selectedOptions[0];
        line.textContent = opt && opt.value && clinicOpt && clinicOpt.value
            ? 'Dr. ' + opt.dataset.doctor + ' at ' + clinicOpt.textContent + ': ' + opt.dataset.fee
            : 'Select a clinic and a doctor to see the consultation fee.';
    };
    clinicSearch.addEventListener('input', debounce(loadClinics));
    clinic.addEventListener('change', () => { doctor.dataset.selected = ''; loadDoctors(); });
    doctor.addEventListener('change', showFee);
    loadClinics().then(() => { if (clinic.value) loadDoctors(); });
}

function initModals() {
    const cancelModal = $('#cancelModal');
    cancelModal?.addEventListener('show.bs.modal', (ev) => {
        const b = ev.relatedTarget;
        $('[data-cancel-form]', cancelModal).action = b.dataset.actionUrl;
        $('[data-cancel-summary]', cancelModal).textContent = b.dataset.summary || '';
        $('#cancel_reason', cancelModal).value = '';
    });

    const rs = $('#rescheduleModal');
    if (!rs) return;
    const picker = $('[data-slot-picker]', rs);
    const submit = $('[data-reschedule-submit]', rs);
    rs.addEventListener('show.bs.modal', (ev) => {
        const b = ev.relatedTarget;
        $('[data-reschedule-form]', rs).action = b.dataset.actionUrl;
        $('[data-reschedule-summary]', rs).textContent = b.dataset.summary || '';
        picker.dataset.doctorId = b.dataset.doctorId;
        picker.dataset.clinicId = b.dataset.clinicId;
        $('[data-slot-date]', picker).value = '';
        $('[data-slot-list]', picker).replaceChildren();
        $('[data-slot-time]', picker).value = '';
        $('[data-slot-status]', picker).textContent = 'Choose a date to see available times.';
        submit.disabled = true;
    });
    $('[data-slot-time]', picker).addEventListener('change', (e) => { submit.disabled = !e.target.value; });
}

function initFamilySummary() {
    const sel = $('[data-family-select]');
    const out = $('[data-family-summary]');
    if (!sel || !out) return;
    const render = () => {
        const opt = sel.selectedOptions[0];
        out.textContent = sel.value ? `This appointment is for: ${opt.textContent}. It will be booked on your account.` : 'This appointment is for you.';
    };
    sel.addEventListener('change', render);
    render();
}

document.addEventListener('DOMContentLoaded', () => {
    initFamilySummary();
    $$('[data-slot-picker]').forEach(initSlotPicker);
    initBookingForm();
    initModals();
    // Disable the submit button until a time slot was picked on forms that require one.
    $$('form[data-needs-slot]').forEach((f) => {
        const btn = $('[type=submit]', f), t = $('[data-slot-time]', f);
        const sync = () => { btn.disabled = !t.value; };
        t.addEventListener('change', sync);
        sync();
    });
});
