@extends('layouts.app')
@section('title', 'Edit profile')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['My profile', route('patient.profile.show')], ['Edit', null]]" />
<h1 class="h3 mb-3">Edit profile</h1>
<div class="card" style="max-width:48rem"><div class="card-body p-4">
    <form method="POST" action="{{ route('patient.profile.update') }}" data-loading novalidate>
        @csrf @method('PUT')
        <div class="row">
            <div class="col-md-6"><x-form.input name="full_name" label="Full name" :value="$patient->full_name" autocomplete="name" required /></div>
            <div class="col-md-6"><x-form.input name="phone" label="Phone" type="tel" :value="$user->phone" autocomplete="tel" inputmode="tel" /></div>
            <div class="col-md-6 mb-3"><label class="form-label" for="email_ro">Email (login)</label><input id="email_ro" class="form-control" value="{{ $user->email }}" disabled aria-describedby="email_help"><div id="email_help" class="form-text">Your email is your login and cannot be changed here.</div></div>
            <div class="col-md-6"><x-form.input name="dob" label="Date of birth" type="date" :value="$patient->dob?->format('Y-m-d')" autocomplete="bday" /></div>
            <div class="col-md-4 mb-3"><label class="form-label" for="gender">Gender</label>
                <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror"><option value="">Prefer not to say</option>@foreach (['Male', 'Female', 'Other'] as $g)<option @selected(old('gender', $patient->gender) === $g)>{{ $g }}</option>@endforeach</select>@error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4 mb-3"><label class="form-label" for="blood_group">Blood group</label>
                <select id="blood_group" name="blood_group" class="form-select @error('blood_group') is-invalid @enderror"><option value="">Unknown</option>
                    @if ($patient->blood_group && ! in_array($patient->blood_group, $bloodGroups, true))<option value="{{ $patient->blood_group }}" selected>{{ $patient->blood_group }} (saved value)</option>@endif
                    @foreach ($bloodGroups as $b)<option @selected(old('blood_group', $patient->blood_group) === $b)>{{ $b }}</option>@endforeach</select>@error('blood_group')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><x-form.input name="emergency_contact" label="Emergency contact" :value="$patient->emergency_contact" maxlength="100" /></div>
            <div class="col-12"><x-form.input name="address" label="Address" :value="$patient->address" autocomplete="street-address" /></div>
            <div class="col-md-4 mb-3"><label class="form-label" for="state_id">State</label>
                <select id="state_id" name="state_id" class="form-select @error('state_id') is-invalid @enderror" data-cities-url="{{ route('locations.cities') }}"><option value="">Select state</option>@foreach ($states as $s)<option value="{{ $s->id }}" @selected((int) old('state_id', $patient->state_id) === $s->id)>{{ $s->name }}</option>@endforeach</select>@error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4 mb-3"><label class="form-label" for="city_id">City</label>
                <select id="city_id" name="city_id" class="form-select @error('city_id') is-invalid @enderror" data-selected="{{ old('city_id', $patient->city_id) }}"><option value="">Select city</option>@foreach ($cities as $c)<option value="{{ $c->id }}" @selected((int) old('city_id', $patient->city_id) === $c->id)>{{ $c->name }}</option>@endforeach</select>@error('city_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4 mb-3"><label class="form-label" for="area_name">Area</label>
                <input id="area_name" name="area_name" type="text" maxlength="150" autocomplete="address-level3" class="form-control @error('area_name') is-invalid @enderror" value="{{ old('area_name', $patient->area_label) }}">@error('area_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><x-form.input name="allergies" label="Known allergies" :value="$patient->allergies" /></div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Save changes</button><a class="btn btn-outline-secondary" href="{{ route('patient.profile.show') }}">Cancel</a></div>
    </form>
</div></div>
@endsection
