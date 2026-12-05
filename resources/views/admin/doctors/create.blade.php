@extends('layouts.app')
@section('title', 'Add verified doctor')
@section('content')
@php
    $orgTypes = ['clinic' => 'Clinic', 'hospital' => 'Hospital', 'diagnostic_center' => 'Diagnostic centre', 'multi_speciality_hospital' => 'Multi-speciality hospital', 'other' => 'Other'];
    $mode = old('clinic_mode', 'existing');
    $err = fn ($f) => $errors->first($f);
    $field = function (string $name, string $label, string $type = 'text', bool $req = false, array $extra = []) use ($err) {
        $id = 'f_'.$name; $e = $err($name);
        return '<div class="'.($extra['col'] ?? 'col-md-4').'"><label class="form-label" for="'.$id.'">'.e($label).($req ? ' <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">(required)</span>' : '').'</label>'
            .'<input class="form-control'.($e ? ' is-invalid' : '').'" id="'.$id.'" name="'.$name.'" type="'.$type.'" value="'.e($type === 'file' ? '' : old($name)).'"'.($req ? ' required' : '')
            .(isset($extra['max']) ? ' maxlength="'.$extra['max'].'"' : '').(isset($extra['accept']) ? ' accept="'.$extra['accept'].'"' : '').(isset($extra['step']) ? ' step="'.$extra['step'].'"' : '').(isset($extra['min']) ? ' min="'.$extra['min'].'"' : '')
            .($e ? ' aria-invalid="true"' : '').'>'.($e ? '<div class="invalid-feedback">'.e($e).'</div>' : '').'</div>';
    };
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
    <h1 class="h3 mb-0">Add verified doctor</h1>
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.applications.index') }}">Applications</a>
</div>
<p class="text-body-secondary">Enter the doctor's details and documents, and choose the clinic or hospital. On save the system generates the <strong>Doctor ID</strong>, the <strong>Clinic / Hospital ID</strong> (for a new organisation) and a <strong>password</strong>. The clinic then appears in patient clinic search.</p>

@if ($errors->any())<div class="alert alert-danger" role="alert"><strong>Please fix the highlighted fields.</strong> {{ $errors->count() }} problem(s) found.</div>@endif

<form method="POST" action="{{ route('admin.doctors.store') }}" enctype="multipart/form-data" data-loading novalidate>
@csrf

<div class="card mb-4"><div class="card-body">
    <h2 class="h5">1. Personal information</h2>
    <div class="row g-3">
        {!! $field('first_name', 'First name', 'text', true, ['max' => 60]) !!}
        {!! $field('middle_name', 'Middle name', 'text', false, ['max' => 60]) !!}
        {!! $field('last_name', 'Last name', 'text', true, ['max' => 60]) !!}
        {!! $field('dob', 'Date of birth', 'date', true) !!}
        <div class="col-md-4"><label class="form-label" for="f_gender">Gender <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('gender') is-invalid @enderror" id="f_gender" name="gender" required>
                <option value="">Select</option>@foreach (['Male', 'Female', 'Other'] as $g)<option @selected(old('gender') === $g)>{{ $g }}</option>@endforeach
            </select>@error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        {!! $field('mobile', 'Mobile number', 'tel', true, ['max' => 20]) !!}
        {!! $field('email', 'E-mail (account login contact)', 'email', true, ['max' => 150, 'col' => 'col-md-6']) !!}
        {!! $field('address', 'Residential address', 'text', true, ['max' => 255, 'col' => 'col-md-6']) !!}
        <div class="col-md-4"><label class="form-label" for="p_state">State <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('state_id') is-invalid @enderror" id="p_state" name="state_id" required><option value="">Select state</option>@foreach ($states as $s)<option value="{{ $s->id }}" @selected(old('state_id') == $s->id)>{{ $s->name }}</option>@endforeach</select>@error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="p_city">City <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('city_id') is-invalid @enderror" id="p_city" name="city_id" required data-selected="{{ old('city_id') }}"><option value="">Select city</option></select>@error('city_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        {!! $field('area_name', 'Area', 'text', false, ['max' => 150, 'col' => 'col-md-4']) !!}
    </div>
</div></div>

<div class="card mb-4"><div class="card-body">
    <h2 class="h5">2. Professional information</h2>
    <div class="row g-3">
        {!! $field('specialization', 'Specialization', 'text', true, ['max' => 100]) !!}
        {!! $field('qualification', 'Qualification', 'text', true, ['max' => 150]) !!}
        {!! $field('university', 'University / college', 'text', false, ['max' => 150]) !!}
        {!! $field('registration_number', 'Medical registration number', 'text', true, ['max' => 60]) !!}
        {!! $field('registration_authority', 'Registration authority / council', 'text', true, ['max' => 120]) !!}
        {!! $field('registration_year', 'Registration year', 'number', false, ['min' => 1950]) !!}
        {!! $field('experience_years', 'Years of experience', 'number', true, ['min' => 0]) !!}
        {!! $field('consultation_fee', 'Consultation fee', 'number', false, ['min' => 0, 'step' => '0.01']) !!}
        {!! $field('languages_known', 'Languages known', 'text', false, ['max' => 150]) !!}
        <div class="col-12"><label class="form-label" for="f_bio">About the doctor</label><textarea class="form-control @error('bio') is-invalid @enderror" id="f_bio" name="bio" rows="2" maxlength="1000">{{ old('bio') }}</textarea>@error('bio')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    </div>
</div></div>

<div class="card mb-4"><div class="card-body">
    <h2 class="h5">3. Professional documents</h2>
    <p class="small text-body-secondary">PDF, JPG or PNG, up to 10&nbsp;MB each. Files are stored privately and only admins can open them.</p>
    <div class="row g-3">
        {!! $field('degree_certificate', 'Degree certificate', 'file', true, ['accept' => '.pdf,.jpg,.jpeg,.png', 'col' => 'col-md-6']) !!}
        {!! $field('medical_registration_certificate', 'Medical registration certificate', 'file', true, ['accept' => '.pdf,.jpg,.jpeg,.png', 'col' => 'col-md-6']) !!}
        {!! $field('identity_proof', 'Identity proof', 'file', true, ['accept' => '.pdf,.jpg,.jpeg,.png', 'col' => 'col-md-6']) !!}
        {!! $field('additional_certificate', 'Additional certificate (optional)', 'file', false, ['accept' => '.pdf,.jpg,.jpeg,.png', 'col' => 'col-md-6']) !!}
        {!! $field('profile_photo', 'Profile photo (optional)', 'file', false, ['accept' => '.pdf,.jpg,.jpeg,.png', 'col' => 'col-md-6']) !!}
    </div>
    <div class="form-check mt-3">
        <input class="form-check-input @error('documents_verified') is-invalid @enderror" type="checkbox" id="documents_verified" name="documents_verified" value="1" @checked(old('documents_verified')) required>
        <label class="form-check-label" for="documents_verified">I have checked these documents and confirm they are genuine. Registration number is self-reported and not verified with any external authority.</label>
        @error('documents_verified')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>
</div></div>

<div class="card mb-4"><div class="card-body">
    <h2 class="h5">4. Clinic or hospital</h2>
    <div class="mb-3" role="radiogroup" aria-label="Clinic or hospital">
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="clinic_mode" id="mode_existing" value="existing" @checked($mode === 'existing')><label class="form-check-label" for="mode_existing">Existing clinic / hospital</label></div>
        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="clinic_mode" id="mode_new" value="new" @checked($mode === 'new')><label class="form-check-label" for="mode_new">New clinic / hospital</label></div>
        @error('clinic_mode')<div class="text-danger small">{{ $message }}</div>@enderror
    </div>

    <div id="section_existing" class="row g-3">
        <div class="col-md-4"><label class="form-label" for="e_state">State</label><select class="form-select" id="e_state"><option value="">Select state</option>@foreach ($states as $s)<option value="{{ $s->id }}" @selected(old('existing_state') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="e_city">City</label><select class="form-select" id="e_city" data-selected="{{ old('existing_city') }}"><option value="">Select city</option></select></div>
        <div class="col-md-4"><label class="form-label" for="e_clinic">Clinic / hospital <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('existing_clinic_id') is-invalid @enderror" id="e_clinic" name="existing_clinic_id" data-selected="{{ old('existing_clinic_id') }}" data-url="{{ route('admin.doctors.clinics') }}"><option value="">Select city first</option></select>
            @error('existing_clinic_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <input type="hidden" name="existing_state" id="existing_state_val" value="{{ old('existing_state') }}"><input type="hidden" name="existing_city" id="existing_city_val" value="{{ old('existing_city') }}">
    </div>

    <div id="section_new" class="row g-3">
        {!! $field('clinic_name', 'Clinic / hospital name', 'text', true, ['max' => 150, 'col' => 'col-md-6']) !!}
        <div class="col-md-6"><label class="form-label" for="f_org_type">Type <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('org_type') is-invalid @enderror" id="f_org_type" name="org_type">@foreach ($orgTypes as $v => $l)<option value="{{ $v }}" @selected(old('org_type', 'clinic') === $v)>{{ $l }}</option>@endforeach</select>@error('org_type')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="c_state">State <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('clinic_state_id') is-invalid @enderror" id="c_state" name="clinic_state_id"><option value="">Select state</option>@foreach ($states as $s)<option value="{{ $s->id }}" @selected(old('clinic_state_id') == $s->id)>{{ $s->name }}</option>@endforeach</select>@error('clinic_state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label" for="c_city">City <span class="text-danger" aria-hidden="true">*</span></label>
            <select class="form-select @error('clinic_city_id') is-invalid @enderror" id="c_city" name="clinic_city_id" data-selected="{{ old('clinic_city_id') }}"><option value="">Select city</option></select>@error('clinic_city_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        {!! $field('clinic_area_name', 'Area', 'text', true, ['max' => 150, 'col' => 'col-md-4']) !!}
        {!! $field('clinic_address', 'Street address', 'text', true, ['max' => 255, 'col' => 'col-md-8']) !!}
        {!! $field('clinic_pincode', 'Pincode', 'text', false, ['max' => 10]) !!}
        {!! $field('clinic_phone', 'Phone', 'tel', true, ['max' => 20]) !!}
        {!! $field('clinic_email', 'E-mail', 'email', false, ['max' => 150]) !!}
        {!! $field('opening_time', 'Opening time', 'time') !!}
        {!! $field('closing_time', 'Closing time', 'time') !!}
    </div>
</div></div>

<button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-person-check me-1" aria-hidden="true"></i>Verify &amp; create doctor</button>
<a class="btn btn-link" href="{{ route('admin.dashboard') }}">Cancel</a>
</form>
@endsection

@push('scripts')
<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    var citiesUrl = @json(route('locations.cities'));
    function load(select, url, params, placeholder, selected, label) {
        select.innerHTML = '';
        var first = document.createElement('option'); first.value = ''; first.textContent = placeholder; select.appendChild(first);
        if (!params) { select.disabled = false; return Promise.resolve(); }
        return fetch(url + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (rows) {
                rows.forEach(function (row) {
                    var o = document.createElement('option'); o.value = row.id; o.textContent = label ? label(row) : row.name;
                    if (selected && String(selected) === String(row.id)) o.selected = true;
                    select.appendChild(o);
                });
            }).catch(function () {});
    }
    function chain(state, city) {
        function cities(sel) { return load(city, citiesUrl, state.value ? { state_id: state.value } : null, 'Select city', sel); }
        state.addEventListener('change', function () { cities(null); });
        if (state.value) cities(city.dataset.selected);
    }
    var $ = function (id) { return document.getElementById(id); };
    chain($('p_state'), $('p_city'));
    chain($('c_state'), $('c_city'));

    // Existing clinic picker: state -> city -> approved clinics of that city.
    var es = $('e_state'), ec = $('e_city'), ecl = $('e_clinic');
    function clinics(sel) { return load(ecl, ecl.dataset.url, ec.value ? { city_id: ec.value } : null, ec.value ? 'Select clinic / hospital' : 'Select city first', sel, function (r) { return r.name + (r.address ? ' - ' + r.address : ''); }); }
    function ecities(sel) { return load(ec, citiesUrl, es.value ? { state_id: es.value } : null, 'Select city', sel).then(function () { return clinics(ecl.dataset.selected); }); }
    es.addEventListener('change', function () { $('existing_state_val').value = es.value; ecities(null); });
    ec.addEventListener('change', function () { $('existing_city_val').value = ec.value; clinics(null); });
    if (es.value) ecities(ec.dataset.selected);

    // Show only the chosen clinic section; hidden fields are disabled so they are not submitted.
    function toggle() {
        var isNew = $('mode_new').checked;
        [['section_new', isNew], ['section_existing', !isNew]].forEach(function (p) {
            var box = $(p[0]); box.hidden = !p[1];
            box.querySelectorAll('input,select,textarea').forEach(function (el) { if (el.type !== 'hidden') el.disabled = !p[1]; });
        });
        $('existing_state_val').disabled = isNew; $('existing_city_val').disabled = isNew;
    }
    $('mode_new').addEventListener('change', toggle); $('mode_existing').addEventListener('change', toggle);
    toggle();
})();
</script>
@endpush
