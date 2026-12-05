import test from 'node:test';
import assert from 'node:assert/strict';
import { JSDOM } from 'jsdom';

const PICKER = `
<div data-slot-picker id="picker" data-url="/appointments/slots" data-doctor-id="7" data-clinic-id="3">
  <input type="date" data-slot-date>
  <span data-slot-duration></span>
  <div data-slot-status></div>
  <div data-slot-list></div>
  <input type="hidden" name="requested_time" data-slot-time>
</div>`;

async function boot(html, fetchImpl) {
    const dom = new JSDOM(`<!doctype html><body>${html}</body>`, { url: 'http://localhost/' });
    const w = dom.window;
    Object.assign(globalThis, { window: w, document: w.document, Event: w.Event, Option: w.Option, fetch: fetchImpl });
    await import(`../../resources/js/appointments.js?${Math.random()}`);
    w.document.dispatchEvent(new w.Event('DOMContentLoaded'));
    return w;
}
const json = (body, status = 200) => Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(body) });
const tick = () => new Promise((r) => setTimeout(r, 10));
const pickDate = async (w, date) => {
    const el = w.document.querySelector('[data-slot-date]');
    el.value = date;
    el.dispatchEvent(new w.Event('change', { bubbles: true }));
    await tick();
};
const SLOTS = { duration_minutes: 15, slots: [
    { start: '10:00:00', end: '10:15:00', label: '10:00', available: true, reason: null },
    { start: '10:15:00', end: '10:30:00', label: '10:15', available: false, reason: 'booked' },
    { start: '10:30:00', end: '10:45:00', label: '10:30', available: false, reason: 'past' },
    { start: '10:45:00', end: '11:00:00', label: '10:45', available: true, reason: null },
] };

test('requests slots with doctor, clinic and date and renders them', async () => {
    let called;
    const w = await boot(PICKER, (url) => { called = url; return json(SLOTS); });
    await pickDate(w, '2030-01-14');
    const u = new URL(called, 'http://x');
    assert.equal(u.pathname, '/appointments/slots');
    assert.deepEqual([u.searchParams.get('doctor_id'), u.searchParams.get('clinic_id'), u.searchParams.get('date')], ['7', '3', '2030-01-14']);
    const radios = [...w.document.querySelectorAll('[data-slot-list] input[type=radio]')];
    assert.equal(radios.length, 4);
    assert.deepEqual(radios.map((r) => r.disabled), [false, true, true, false]);
    const labels = [...w.document.querySelectorAll('[data-slot-list] label')].map((l) => l.textContent);
    assert.deepEqual(labels, ['10:00', '10:15 (taken)', '10:30 (passed)', '10:45']);
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /2 time\(s\) available/);
    assert.equal(w.document.querySelector('[data-slot-duration]').textContent, '(15 min each)');
});

test('choosing a slot stores its start time in the hidden field and notifies listeners', async () => {
    const w = await boot(PICKER, () => json(SLOTS));
    let notified = 0;
    w.document.querySelector('[data-slot-time]').addEventListener('change', () => notified++);
    await pickDate(w, '2030-01-14');
    w.document.querySelectorAll('[data-slot-list] input')[3].click();
    assert.equal(w.document.querySelector('[data-slot-time]').value, '10:45:00');
    assert.ok(notified >= 1);
});

test('changing the date clears a previously chosen time', async () => {
    const w = await boot(PICKER, () => json(SLOTS));
    await pickDate(w, '2030-01-14');
    w.document.querySelectorAll('[data-slot-list] input')[0].click();
    assert.equal(w.document.querySelector('[data-slot-time]').value, '10:00:00');
    await pickDate(w, '2030-01-21');
    assert.equal(w.document.querySelector('[data-slot-time]').value, '');
});

test('shows helpful empty states', async () => {
    let body = { duration_minutes: 15, slots: [] };
    const w = await boot(PICKER, () => json(body));
    await pickDate(w, '2030-01-15');
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /No appointments are offered on this day/);
    body = { duration_minutes: 15, slots: [{ start: '10:00:00', end: '10:15:00', label: '10:00', available: false, reason: 'booked' }] };
    await pickDate(w, '2030-01-16');
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /All times on this day are taken/);
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /waitlist/);
});

test('shows friendly errors for 403, 429 and server failures, and recovers', async () => {
    let status = 429;
    const w = await boot(PICKER, () => json({}, status));
    await pickDate(w, '2030-01-14');
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /Too many requests/);
    status = 403; await pickDate(w, '2030-01-15');
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /do not have access/);
    status = 500; await pickDate(w, '2030-01-16');
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /Could not load data/);
    status = 200; globalThis.fetch = () => json(SLOTS); await pickDate(w, '2030-01-17');
    assert.equal(w.document.querySelector('[data-slot-status]').classList.contains('text-danger'), false);
});

test('a slow response for an old date never overwrites the newer one', async () => {
    const resolvers = [];
    const w = await boot(PICKER, () => new Promise((resolve) => resolvers.push(resolve)));
    await pickDate(w, '2030-01-14');        // request 1 (pending)
    await pickDate(w, '2030-01-21');        // request 2 (pending)
    resolvers[1]({ ok: true, status: 200, json: () => Promise.resolve({ duration_minutes: 15, slots: [{ start: '12:00:00', end: '12:15:00', label: '12:00', available: true, reason: null }] }) });
    await tick();
    resolvers[0]({ ok: true, status: 200, json: () => Promise.resolve(SLOTS) });   // stale answer arrives last
    await tick();
    const labels = [...w.document.querySelectorAll('[data-slot-list] label')].map((l) => l.textContent);
    assert.deepEqual(labels, ['12:00']);
});

test('does not call the server until clinic, doctor and date are known', async () => {
    let calls = 0;
    const html = PICKER.replace('data-doctor-id="7" ', '').replace('data-clinic-id="3"', 'data-doctor-selector="#d" data-clinic-selector="#c"') + '<select id="d"><option value="">-</option></select><select id="c"><option value="">-</option></select>';
    const w = await boot(html, () => { calls++; return json(SLOTS); });
    await pickDate(w, '2030-01-14');
    assert.equal(calls, 0);
    assert.match(w.document.querySelector('[data-slot-status]').textContent, /Choose a clinic and doctor first/);
});

test('server-supplied names are inserted as text, never as HTML', async () => {
    const evil = '<img src=x onerror="window.__pwned=1">';
    const html = `<form data-booking-form data-clinics-url="/c" data-doctors-url="/d"><input id="clinic_q"><select id="clinic_id"></select><select id="doctor_id"></select><div data-lookup-status></div></form>`;
    const w = await boot(html, (url) => url.startsWith('/c') ? json([{ id: 1, name: evil }]) : json([{ id: 5, full_name: evil, specialization: '<b>x</b>' }]));
    await tick(); await tick();
    const clinic = w.document.querySelector('#clinic_id');
    assert.ok([...clinic.options].some((o) => o.textContent === evil));
    clinic.value = '1';
    clinic.dispatchEvent(new w.Event('change'));
    await tick(); await tick();
    assert.equal(w.document.querySelectorAll('img').length, 0, 'no element must be created from data');
    assert.equal(w.__pwned, undefined);
    assert.ok([...w.document.querySelector('#doctor_id').options].some((o) => o.textContent.includes(evil)));
});

test('the reschedule dialog fills its target, resets the picker and only enables submit once a time is chosen', async () => {
    const html = `<div id="rescheduleModal"><form data-reschedule-form action="#"><p data-reschedule-summary></p>${PICKER}<button data-reschedule-submit disabled></button></form></div>
        <button id="open" data-action-url="/patient/appointments/9/reschedule" data-doctor-id="7" data-clinic-id="3" data-summary="APT-1 on 14 Jan"></button>`;
    const w = await boot(html, () => json(SLOTS));
    const modal = w.document.querySelector('#rescheduleModal');
    const ev = new w.Event('show.bs.modal'); ev.relatedTarget = w.document.querySelector('#open');
    modal.dispatchEvent(ev);
    assert.equal(modal.querySelector('form').getAttribute('action'), '/patient/appointments/9/reschedule');
    assert.equal(modal.querySelector('[data-reschedule-summary]').textContent, 'APT-1 on 14 Jan');
    const submit = modal.querySelector('[data-reschedule-submit]');
    assert.equal(submit.disabled, true);
    await pickDate(w, '2030-01-14');
    assert.equal(submit.disabled, true, 'still disabled until a slot is picked');
    modal.querySelectorAll('[data-slot-list] input')[0].click();
    assert.equal(submit.disabled, false);
});

test('the cancel dialog points at the right URL and clears the previous reason', async () => {
    const html = `<div id="cancelModal"><form data-cancel-form action="#"><p data-cancel-summary></p><input id="cancel_reason" value="old reason"></form></div>
        <button id="open" data-action-url="/receptionist/requests/4/cancel" data-summary="Request for Dr. X"></button>`;
    const w = await boot(html, () => json({}));
    const modal = w.document.querySelector('#cancelModal');
    const ev = new w.Event('show.bs.modal'); ev.relatedTarget = w.document.querySelector('#open');
    modal.dispatchEvent(ev);
    assert.equal(modal.querySelector('form').getAttribute('action'), '/receptionist/requests/4/cancel');
    assert.equal(modal.querySelector('#cancel_reason').value, '');
    assert.equal(modal.querySelector('[data-cancel-summary]').textContent, 'Request for Dr. X');
});

test('forms that need a slot keep their submit button disabled until one is chosen', async () => {
    const html = `<form data-needs-slot>${PICKER}<button type="submit">Send</button></form>`;
    const w = await boot(html, () => json(SLOTS));
    const btn = w.document.querySelector('button[type=submit]');
    assert.equal(btn.disabled, true);
    await pickDate(w, '2030-01-14');
    w.document.querySelectorAll('[data-slot-list] input')[0].click();
    assert.equal(btn.disabled, false);
});

const FEE_FORM = `<form data-booking-form data-clinics-url="/c" data-doctors-url="/d"><input id="clinic_q"><select id="clinic_id"></select><select id="doctor_id"></select><div data-lookup-status></div>
  <div data-fee-summary><div data-fee-line>Select a clinic and a doctor to see the consultation fee.</div></div></form>`;
const feeBackend = (doctors) => (url) => url.startsWith('/c') ? json([{ id: 1, name: 'City A Hospital' }]) : json(doctors);

test('the fee panel names the clinic, the doctor and the fee once both are chosen', async () => {
    const w = await boot(FEE_FORM, feeBackend([{ id: 5, full_name: 'Asha Rao', specialization: 'General', fee: '800.00', fee_label: '₹800.00' }]));
    await tick(); await tick();
    const line = w.document.querySelector('[data-fee-line]');
    assert.match(line.textContent, /Select a clinic and a doctor/);
    const clinic = w.document.querySelector('#clinic_id');
    clinic.value = '1'; clinic.dispatchEvent(new w.Event('change'));
    await tick(); await tick();
    const doctor = w.document.querySelector('#doctor_id');
    assert.ok([...doctor.options].some((o) => o.textContent === 'Asha Rao - General (₹800.00)'), 'the fee is part of each doctor option');
    doctor.value = '5'; doctor.dispatchEvent(new w.Event('change'));
    assert.equal(line.textContent, 'Dr. Asha Rao at City A Hospital: ₹800.00');
    doctor.value = ''; doctor.dispatchEvent(new w.Event('change'));
    assert.match(line.textContent, /Select a clinic and a doctor/);
});

test('a doctor without a fee shows "Fee not available", never a zero amount', async () => {
    const w = await boot(FEE_FORM, feeBackend([{ id: 6, full_name: 'No Fee', specialization: '', fee: null, fee_label: 'Fee not available' }, { id: 7, full_name: 'Old Server', specialization: '' }]));
    await tick(); await tick();
    const clinic = w.document.querySelector('#clinic_id');
    clinic.value = '1'; clinic.dispatchEvent(new w.Event('change'));
    await tick(); await tick();
    const doctor = w.document.querySelector('#doctor_id');
    for (const id of ['6', '7']) {
        doctor.value = id; doctor.dispatchEvent(new w.Event('change'));
        assert.match(w.document.querySelector('[data-fee-line]').textContent, /: Fee not available$/);
        assert.doesNotMatch(w.document.querySelector('[data-fee-line]').textContent, /₹0|0\.00/);
    }
});

test('the fee panel writes names as text, never as HTML', async () => {
    const evil = '<img src=x onerror="window.__pwned=2">';
    const w = await boot(FEE_FORM, feeBackend([{ id: 5, full_name: evil, specialization: '', fee: '800.00', fee_label: '₹800.00' }]));
    await tick(); await tick();
    const clinic = w.document.querySelector('#clinic_id');
    clinic.value = '1'; clinic.dispatchEvent(new w.Event('change'));
    await tick(); await tick();
    const doctor = w.document.querySelector('#doctor_id');
    doctor.value = '5'; doctor.dispatchEvent(new w.Event('change'));
    assert.equal(w.document.querySelectorAll('img').length, 0);
    assert.equal(w.__pwned, undefined);
    assert.ok(w.document.querySelector('[data-fee-line]').textContent.includes(evil));
});

test('a 422 from the look-up (patient has no city) shows the server message', async () => {
    const html = `<form data-booking-form data-clinics-url="/c" data-doctors-url="/d"><input id="clinic_q"><select id="clinic_id"></select><select id="doctor_id"></select><div data-lookup-status></div></form>`;
    const w = await boot(html, () => json({ message: 'Please complete your location (state and city) in your profile.' }, 422));
    await tick(); await tick();
    assert.match(w.document.querySelector('[data-lookup-status]').textContent, /Please complete your location/);
});
