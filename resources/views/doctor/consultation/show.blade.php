@extends('layouts.app')
@section('title', 'Consultation')
@section('content')
@php($name = $a->familyMember?->full_name ?? $patient->full_name)
<x-breadcrumbs :items="[['Appointments', route('doctor.appointments.index')], [$a->booking_code ?? '#'.$a->id, route('appointments.show', $a)], ['Consultation', null]]" />
<div class="cc-page-header d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h3 mb-1">Consultation — {{ $name }}</h1>
        <div class="text-body-secondary">{{ $a->appointment_date->format('D, d M Y') }} {{ substr($a->appointment_time, 0, 5) }} · {{ $a->clinic->name }} · <x-status-badge :status="$a->status" /> ·
            @if ($a->consultation_mode === 'ONLINE')<span class="badge text-bg-info" data-testid="visit-type"><i class="bi bi-camera-video me-1" aria-hidden="true"></i>Online</span>@else<span class="badge text-bg-secondary" data-testid="visit-type"><i class="bi bi-person me-1" aria-hidden="true"></i>In-person</span>@endif</div>
    </div>
    <div class="d-flex flex-wrap gap-2 d-print-none">
        <a class="btn btn-outline-secondary" href="{{ route('doctor.patients.history', $patient) }}"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>Patient history</a>
        @foreach ((\App\Services\Appointments\BookingService::TRANSITIONS[$a->status] ?? []) as $next)
            @continue(in_array($next, ['CANCELLED', 'NO_SHOW', 'COMPLETED'], true))   {{-- completing is done only by MARK AS COMPLETE below --}}
            <form method="POST" action="{{ route('doctor.appointments.status', $a) }}" data-loading>@csrf<input type="hidden" name="status" value="{{ $next }}"><button class="btn btn-outline-success" type="submit">Mark {{ strtolower(str_replace('_', ' ', $next)) }}</button></form>
        @endforeach
    </div>
</div>

@if (! $editable)
    <div class="alert alert-info" role="status"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        @if ($a->status === 'COMPLETED') This consultation is completed. Records are read-only; signed notes accept addenda and finalized prescriptions can be cancelled.
        @elseif ($a->status === 'CONFIRMED') The patient has not been checked in yet. You can review the record and vitals can be taken; mark them <strong>checked in</strong>, then <strong>in consultation</strong>, to start documenting.
        @else This appointment is {{ strtolower(str_replace('_', ' ', $a->status)) }}; clinical entries are closed. @endif
    </div>
@endif

<div class="row g-4">
    <div class="col-xl-4 order-xl-2">
        <div class="card mb-4"><div class="card-body">
            <h2 class="h6 text-uppercase text-body-secondary">Patient</h2>
            <dl class="row mb-0 small">
                <dt class="col-5">Patient ID</dt><dd class="col-7">{{ $patient->patient_code }}</dd>
                <dt class="col-5">Age / sex</dt><dd class="col-7">{{ $subject->dob ? $subject->dob->age.' y' : '—' }} / {{ $subject->gender ?? '—' }}</dd>
                <dt class="col-5">Blood group</dt><dd class="col-7">{{ $subject->blood_group ?? '—' }}</dd>
                <dt class="col-5">Allergies</dt><dd class="col-7">@if ($subject->allergies)<span class="badge text-bg-danger">{{ $subject->allergies }}</span>@else <span class="text-body-secondary">None recorded</span>@endif</dd>
            </dl>
            @if ($a->familyMember)<p class="small text-body-secondary mt-2 mb-0">Booked for {{ $a->familyMember->full_name }} by account holder {{ $patient->full_name }}. Age, allergies, blood group and readings shown belong to {{ $a->familyMember->full_name }}; the account holder's own records are kept separate.</p>@endif
        </div></div>
        @if ($lastVitals)<div class="card mb-4"><div class="card-body"><h2 class="h6 text-uppercase text-body-secondary">Previous reading</h2>
            @include('clinical._vitals-table', ['vitals' => collect([$lastVitals])])</div></div>@endif
    </div>

    <div class="col-xl-8 order-xl-1">
        {{-- ============ Vitals ============ --}}
        <section class="card mb-4" id="vitals" aria-labelledby="h-vitals"><div class="card-body">
            <h2 class="h5" id="h-vitals"><i class="bi bi-heart-pulse me-1 text-brand" aria-hidden="true"></i>Vitals <span class="badge text-bg-secondary align-middle">{{ $vitalsHere->count() }}</span></h2>
            @include('clinical._vitals-table', ['vitals' => $vitalsHere])
            @if ($vitalsOpen)
                <details class="mt-3" {{ $errors->hasAny(['systolic', 'diastolic', 'pulse', 'temperature_f', 'spo2', 'weight_kg', 'height_cm', 'blood_sugar', 'respiratory_rate']) ? 'open' : '' }}>
                    <summary class="fw-semibold">Record a new reading</summary>
                    <div class="mt-2">@include('clinical._vitals-form', ['action' => route('doctor.vitals.store', $a), 'idp' => 'dv'])</div>
                </details>
            @endif
        </div></section>

        {{-- ============ Diagnoses ============ --}}
        <section class="card mb-4" id="diagnoses" aria-labelledby="h-dx"><div class="card-body">
            <h2 class="h5" id="h-dx"><i class="bi bi-clipboard2-pulse me-1 text-brand" aria-hidden="true"></i>Diagnoses</h2>
            @forelse ($diagnoses as $dx)
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 border-bottom py-2">
                    <div>@if ($dx->is_primary)<span class="badge text-bg-primary me-1">Primary</span>@endif<span class="fw-semibold">{{ $dx->diagnosis_text }}</span>@if ($dx->icd_code) <code class="ms-1">{{ $dx->icd_code }}</code>@endif</div>
                    @if ($editable)
                    <div class="d-flex gap-1 d-print-none">
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#dx-edit-{{ $dx->id }}" aria-expanded="false" aria-controls="dx-edit-{{ $dx->id }}">Edit</button>
                        <form method="POST" action="{{ route('doctor.diagnoses.destroy', $dx) }}" data-confirm="Remove this diagnosis?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove</button></form>
                    </div>
                    <div class="collapse w-100" id="dx-edit-{{ $dx->id }}">
                        <form method="POST" action="{{ route('doctor.diagnoses.update', $dx) }}" class="row g-2 mt-1" data-loading>@csrf @method('PUT')
                            <div class="col-md-7"><label class="form-label small mb-1" for="dxt{{ $dx->id }}">Diagnosis</label><input class="form-control form-control-sm" id="dxt{{ $dx->id }}" name="diagnosis_text" value="{{ $dx->diagnosis_text }}" required maxlength="1000"></div>
                            <div class="col-md-3"><label class="form-label small mb-1" for="dxc{{ $dx->id }}">ICD-10 (optional)</label><input class="form-control form-control-sm" id="dxc{{ $dx->id }}" name="icd_code" value="{{ $dx->icd_code }}" maxlength="20"></div>
                            <div class="col-md-2 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_primary" value="1" id="dxp{{ $dx->id }}" @checked($dx->is_primary)><label class="form-check-label small" for="dxp{{ $dx->id }}">Primary</label></div></div>
                            <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Save changes</button></div>
                        </form>
                    </div>
                    @endif
                </div>
            @empty
                <p class="text-body-secondary mb-2">No diagnosis recorded for this visit.</p>
            @endforelse
            @if ($editable)
            <form method="POST" action="{{ route('doctor.diagnoses.store', $a) }}" class="row g-2 mt-2" data-loading>@csrf
                <div class="col-md-7"><label class="form-label small mb-1" for="dx_new">Add diagnosis</label><input class="form-control form-control-sm @error('diagnosis_text') is-invalid @enderror" id="dx_new" name="diagnosis_text" required maxlength="1000" value="{{ old('diagnosis_text') }}">@error('diagnosis_text')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><label class="form-label small mb-1" for="dx_icd">ICD-10 (optional)</label><input class="form-control form-control-sm @error('icd_code') is-invalid @enderror" id="dx_icd" name="icd_code" maxlength="20" placeholder="J06.9" value="{{ old('icd_code') }}">@error('icd_code')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add</button></div>
            </form>
            @endif
        </div></section>

        {{-- ============ Prescription ============ --}}
        <section class="card mb-4" id="prescription" aria-labelledby="h-rx"><div class="card-body">
            <h2 class="h5" id="h-rx"><i class="bi bi-capsule me-1 text-brand" aria-hidden="true"></i>Prescription</h2>
            @if ($draft)
                <div class="d-flex justify-content-between align-items-center mb-2"><span class="badge text-bg-warning">Draft — not yet issued</span>
                    <form method="POST" action="{{ route('doctor.prescriptions.discard', $draft) }}" data-confirm="Discard this draft and all its medicines?" class="d-print-none">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Discard draft</button></form></div>
                @if ($draft->prescriptionItems->isEmpty())<p class="text-body-secondary">No medicines yet. Add the first one below.</p>
                @else
                <div class="table-responsive" tabindex="0" role="region" aria-label="Medicines on the draft prescription (scrollable table)"><table class="table table-sm align-middle"><caption class="visually-hidden">Medicines on the draft prescription</caption>
                    <thead><tr><th scope="col">Medicine</th><th scope="col">Dose</th><th scope="col">Frequency</th><th scope="col">Duration</th><th scope="col">Food</th><th scope="col">Qty</th><th scope="col"><span class="visually-hidden">Remove</span></th></tr></thead>
                    <tbody>@foreach ($draft->prescriptionItems as $it)<tr>
                        <td><strong>{{ $it->medicine_name }}</strong>@if ($it->instructions)<div class="small text-body-secondary">{{ $it->instructions }}</div>@endif</td>
                        <td>{{ $it->dosage ?? '—' }}</td><td>{{ $it->frequency ?? '—' }}</td><td>{{ $it->duration ?? '—' }}</td><td>{{ $it->before_after_food ?? '—' }}</td><td>{{ $it->quantity }}</td>
                        <td class="text-end"><form method="POST" action="{{ route('doctor.prescriptions.items.destroy', [$draft, $it]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Remove {{ $it->medicine_name }}"><i class="bi bi-trash" aria-hidden="true"></i></button></form></td></tr>@endforeach</tbody></table></div>
                @endif

                <form method="POST" action="{{ route('doctor.prescriptions.items.store', $draft) }}" class="row g-2 mb-3" data-loading data-medicine-form>@csrf
                    <input type="hidden" name="medicine_id" value="" data-medicine-id>
                    <div class="col-md-5"><label class="form-label small mb-1" for="rx_med">Medicine</label>
                        <input class="form-control form-control-sm @error('medicine_name') is-invalid @enderror" id="rx_med" name="medicine_name" list="rx_med_list" autocomplete="off" required maxlength="150" value="{{ old('medicine_name') }}" data-medicine-search="{{ route('doctor.medicines.search') }}">
                        <datalist id="rx_med_list"></datalist>@error('medicine_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">Pick from the catalogue to enable the interaction check; free text is allowed but will be listed as "not checked".</div></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="rx_dose">Dose</label><input class="form-control form-control-sm" id="rx_dose" name="dosage" maxlength="50" placeholder="500 mg" value="{{ old('dosage') }}"></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="rx_freq">Frequency</label><input class="form-control form-control-sm" id="rx_freq" name="frequency" maxlength="50" placeholder="1-0-1" value="{{ old('frequency') }}"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="rx_dur">Duration</label><input class="form-control form-control-sm" id="rx_dur" name="duration" maxlength="50" placeholder="5 days" value="{{ old('duration') }}"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="rx_food">Food</label><select class="form-select form-select-sm" id="rx_food" name="before_after_food"><option value="after">After food</option><option value="before">Before food</option><option value="anytime">Any time</option></select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="rx_qty">Quantity</label><input class="form-control form-control-sm" id="rx_qty" name="quantity" type="number" min="1" max="999" value="{{ old('quantity', 1) }}"></div>
                    <div class="col-12 col-md-5"><label class="form-label small mb-1" for="rx_ins">Instructions</label><input class="form-control form-control-sm" id="rx_ins" name="instructions" maxlength="255" value="{{ old('instructions') }}"></div>
                    <div class="col-12 col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add</button></div>
                </form>

                <form method="POST" action="{{ route('doctor.prescriptions.update', $draft) }}" class="row g-2 mb-3" data-loading>@csrf @method('PUT')
                    <div class="col-md-6"><label class="form-label small mb-1" for="rx_dx">Diagnosis shown on prescription</label><input class="form-control form-control-sm" id="rx_dx" name="diagnosis_text" maxlength="1000" value="{{ old('diagnosis_text', $draft->diagnosis_text) }}"></div>
                    <div class="col-md-6"><label class="form-label small mb-1" for="rx_notes">Advice / notes to patient</label><input class="form-control form-control-sm" id="rx_notes" name="notes" maxlength="2000" value="{{ old('notes', $draft->notes) }}"></div>
                    <div class="col-12"><button class="btn btn-sm btn-outline-primary" type="submit">Save details</button></div>
                </form>

                @if ($draft->prescriptionItems->isNotEmpty())
                    <div class="mb-3">@include('clinical._interaction-report', ['report' => $report, 'idSuffix' => 'd'])</div>
                    @if ($editable)<p class="small text-body-secondary mb-0">This draft is finalized and issued to the patient when you press <strong>MARK AS COMPLETE</strong> at the bottom of the page.</p>@endif
                @endif
            @elseif ($editable)
                <form method="POST" action="{{ route('doctor.prescriptions.store', $a) }}" data-loading>@csrf<button class="btn btn-primary" type="submit"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Start a prescription</button></form>
            @endif

            @if ($issued->isNotEmpty())
                <h3 class="h6 mt-4">Issued for this visit</h3>
                @foreach ($issued as $rx)
                    <div class="border rounded p-3 mb-2">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div><span class="badge text-bg-{{ $rx->status === 'finalized' ? 'success' : 'secondary' }}">{{ ucfirst($rx->status) }}</span>
                                <span class="ms-1">#{{ $rx->id }} · {{ $rx->prescriptionItems->count() }} medicine(s) · {{ $rx->prescription_date->format('d M Y') }}</span>
                                @if ($integrity[$rx->id] === 'tampered')<span class="badge text-bg-danger ms-1">Integrity check FAILED</span>@elseif ($integrity[$rx->id] === 'ok')<span class="badge text-bg-light border ms-1" title="SHA-256 content hash matches">Integrity verified</span>@endif</div>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('prescriptions.show', $rx) }}">Open</a>
                        </div>
                        @if ($rx->status === 'cancelled')<div class="small text-body-secondary mt-1">Cancelled: {{ $rx->cancel_reason }}</div>@endif
                        @can('cancel', $rx)
                            <form method="POST" action="{{ route('doctor.prescriptions.cancel', $rx) }}" class="row g-2 mt-1 d-print-none" data-confirm="Cancel this prescription? The patient will see it as cancelled.">@csrf
                                <div class="col-md-8"><label class="visually-hidden" for="cx{{ $rx->id }}">Reason for cancelling</label><input class="form-control form-control-sm" id="cx{{ $rx->id }}" name="reason" placeholder="Reason for cancelling" required minlength="5" maxlength="255"></div>
                                <div class="col-md-4"><button class="btn btn-sm btn-outline-danger w-100" type="submit">Cancel prescription</button></div></form>
                        @endcan
                    </div>
                @endforeach
            @endif
        </div></section>

        {{-- ============ Consultation note ============ --}}
        <section class="card mb-4" id="note" aria-labelledby="h-note"><div class="card-body">
            <h2 class="h5" id="h-note"><i class="bi bi-journal-medical me-1 text-brand" aria-hidden="true"></i>Consultation note
                @if ($note) <span class="badge text-bg-{{ $note->status === 'signed' ? 'success' : 'warning' }} align-middle">{{ ucfirst($note->status) }}</span>@endif
                @if ($noteIntegrity === 'tampered')<span class="badge text-bg-danger align-middle">Integrity check FAILED</span>@endif</h2>
            @if ($note && $note->status === 'signed')
                <dl class="mb-3">@foreach (['chief_complaint' => 'Chief complaint', 'examination' => 'Examination', 'assessment' => 'Assessment', 'plan' => 'Plan', 'follow_up' => 'Follow-up'] as $k => $label)
                    @if ($note->$k)<dt>{{ $label }}</dt><dd style="white-space: pre-line">{{ $note->$k }}</dd>@endif @endforeach</dl>
                @if ($editable)<form id="consult-form" method="POST" action="{{ route('doctor.consultation.complete', $a) }}" class="d-none">@csrf @method('PUT')</form>@endif
                <p class="small text-body-secondary">Signed {{ $note->signed_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}. Signed notes cannot be edited.</p>
                @foreach ($note->addenda as $ad)<div class="border-start border-3 ps-3 mb-2"><div style="white-space: pre-line">{{ $ad->body }}</div><div class="small text-body-secondary">Addendum · Dr. {{ $ad->doctor->full_name }} · {{ $ad->created_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}</div></div>@endforeach
                <form method="POST" action="{{ route('doctor.notes.addenda', $note) }}" class="mt-3 d-print-none" data-loading>@csrf
                    <label class="form-label small mb-1" for="ad_body">Add an addendum</label>
                    <textarea class="form-control form-control-sm mb-2 @error('body') is-invalid @enderror" id="ad_body" name="body" rows="2" maxlength="5000" required>{{ old('body') }}</textarea>@error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <button class="btn btn-sm btn-outline-primary" type="submit">Add addendum</button></form>
            @elseif ($editable)
                @php($v = fn ($k) => old($k, $prefill?->$k ?? $note?->$k))
                @if ($templates->isNotEmpty())
                    <form method="GET" action="{{ route('doctor.consultation.show', $a) }}" class="row g-2 mb-3 d-print-none"><div class="col-md-8"><label class="form-label small mb-1" for="tpl">Start from a template</label>
                        <select class="form-select form-select-sm" id="tpl" name="template">@foreach ($templates as $t)<option value="{{ $t->id }}" @selected($prefill?->id === $t->id)>{{ $t->title }}</option>@endforeach</select></div>
                        <div class="col-md-4 d-flex align-items-end"><button class="btn btn-sm btn-outline-secondary w-100" type="submit">Load template</button></div>
                        <div class="form-text">Loading a template replaces the unsaved text in the form below.</div></form>
                @endif
                <form id="consult-form" method="POST" action="{{ route('doctor.notes.save', $a) }}" data-loading>@csrf @method('PUT')
                    @if ($prefill)<input type="hidden" name="template_id" value="{{ $prefill->id }}">@elseif ($note?->template_id)<input type="hidden" name="template_id" value="{{ $note->template_id }}">@endif
                    @foreach (['chief_complaint' => 'Chief complaint', 'examination' => 'Examination', 'assessment' => 'Assessment', 'plan' => 'Plan', 'follow_up' => 'Follow-up'] as $k => $label)
                        <div class="mb-2"><label class="form-label small mb-1" for="n_{{ $k }}">{{ $label }}</label><textarea class="form-control form-control-sm @error($k) is-invalid @enderror" id="n_{{ $k }}" name="{{ $k }}" rows="2" maxlength="5000">{{ $v($k) }}</textarea>@error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    @endforeach
                    @include('doctor.consultation._dictation')
                    <button class="btn btn-sm btn-primary" type="submit">Save draft</button>
                </form>
                @if ($note)
                    <form method="POST" action="{{ route('doctor.notes.sign', $note) }}" class="d-inline-block mt-2" data-loading data-confirm="Sign this note? Signed notes cannot be edited (only addenda can be added).">@csrf<button class="btn btn-sm btn-success" type="submit"><i class="bi bi-pen me-1" aria-hidden="true"></i>Sign note</button></form>
                @endif
                <details class="mt-3"><summary class="fw-semibold small">Save these fields as a template</summary>
                    <form method="POST" action="{{ route('doctor.templates.store') }}" class="row g-2 mt-1" data-loading>@csrf
                        <div class="col-md-8"><label class="form-label small mb-1" for="tpl_title">Template name</label><input class="form-control form-control-sm" id="tpl_title" name="title" required maxlength="150"></div>
                        @foreach (['chief_complaint', 'examination', 'assessment', 'plan', 'follow_up'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $note?->$k }}">@endforeach
                        <div class="col-md-4 d-flex align-items-end"><button class="btn btn-sm btn-outline-secondary w-100" type="submit">Save template</button></div>
                        <div class="form-text">Saves the last <em>saved</em> draft's text, not unsaved edits.</div></form>
                    @if ($templates->isNotEmpty())<ul class="list-unstyled small mt-2 mb-0">@foreach ($templates as $t)<li class="d-flex justify-content-between align-items-center border-top py-1">{{ $t->title }}<form method="POST" action="{{ route('doctor.templates.destroy', $t) }}" data-confirm="Delete template '{{ $t->title }}'?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0" type="submit">Delete</button></form></li>@endforeach</ul>@endif
                </details>
            @else
                <p class="text-body-secondary mb-0">@if ($note) <span style="white-space: pre-line">{{ $note->chief_complaint }}</span> @else No note was written for this visit.@endif</p>
                @if ($note)<form method="POST" action="{{ route('doctor.notes.sign', $note) }}" class="mt-2" data-loading data-confirm="Sign this note? It can no longer be edited.">@csrf<button class="btn btn-sm btn-success" type="submit">Sign note</button></form>@endif
            @endif
        </div></section>

        @include('doctor.consultation._patient-note')
        @include('doctor.consultation._checklist')

        {{-- ============ The one final action ============ --}}
        @if ($editable)
        <section class="card mb-4 border-success" id="complete" aria-labelledby="h-complete"><div class="card-body">
            <h2 class="h5" id="h-complete"><i class="bi bi-check2-circle me-1 text-success" aria-hidden="true"></i>Complete this visit</h2>
            @if ($errors->has('complete'))<div class="alert alert-danger" role="alert"><strong>This visit cannot be completed yet:</strong><ul class="mb-0">@foreach ($errors->get('complete') as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
            <p class="small text-body-secondary">Fill in only what this visit needs. MARK AS COMPLETE saves the note above, issues the draft prescription (if any) and completes the appointment, and the patient sees the issued prescription as usual.</p>
            @if ($draft && $draft->prescriptionItems->isNotEmpty() && $report->requiresAcknowledgement())
                <div class="border rounded p-3 mb-3 bg-surface-muted">
                    <div class="form-check mb-2"><input form="consult-form" class="form-check-input" type="checkbox" name="acknowledge" value="1" id="rx_ack" @checked(old('acknowledge'))>
                        <label class="form-check-label" for="rx_ack"><strong>I have reviewed the prescription warnings above</strong> and take responsibility for issuing this prescription.</label></div>
                    <label class="form-label small mb-1" for="rx_ackr">Reason (min. 10 characters, saved with the prescription)</label>
                    <input form="consult-form" class="form-control form-control-sm" id="rx_ackr" name="ack_reason" maxlength="255" value="{{ old('ack_reason') }}">
                </div>
            @endif
            <button type="submit" form="consult-form" formaction="{{ route('doctor.consultation.complete', $a) }}" class="btn btn-success btn-lg" data-complete-consultation><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>MARK AS COMPLETE</button>
        </div></section>
        @endif
    </div>
</div>
@endsection
