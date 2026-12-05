@extends('layouts.app')
@php($editing = $member->exists)
@section('title', $editing ? 'Edit family member' : 'Add family member')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['Family', route('patient.family.index')], [$editing ? 'Edit '.$member->full_name : 'Add member', null]]" />
<h1 class="h3 mb-3">{{ $editing ? 'Edit family member' : 'Add a family member' }}</h1>
<div class="card" style="max-width:46rem"><div class="card-body p-4">
    <form method="POST" action="{{ $editing ? route('patient.family.update', $member) : route('patient.family.store') }}" data-loading novalidate>
        @csrf @if($editing) @method('PUT') @endif
        <p class="text-body-secondary small">Family members do not get their own login. Appointments you book for them stay on your account.</p>
        <div class="row">
            <div class="col-md-8"><x-form.input name="full_name" label="Full name" :value="$member->full_name" required /></div>
            <div class="col-md-4 mb-3"><label class="form-label" for="relationship">Relationship <span class="text-danger" aria-hidden="true">*</span></label>
                <select id="relationship" name="relationship" class="form-select @error('relationship') is-invalid @enderror" required><option value="">Select</option>@foreach ($relationships as $r)<option @selected(old('relationship', $member->relationship) === $r)>{{ $r }}</option>@endforeach</select>@error('relationship')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><x-form.input name="dob" label="Date of birth" type="date" :value="$member->dob?->format('Y-m-d')" /></div>
            <div class="col-md-4 mb-3"><label class="form-label" for="gender">Gender</label>
                <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror"><option value="">Prefer not to say</option>@foreach ($genders as $g)<option @selected(old('gender', $member->gender) === $g)>{{ $g }}</option>@endforeach</select>@error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4 mb-3"><label class="form-label" for="blood_group">Blood group</label>
                <select id="blood_group" name="blood_group" class="form-select @error('blood_group') is-invalid @enderror"><option value="">Unknown</option>@foreach ($bloodGroups as $b)<option @selected(old('blood_group', $member->blood_group) === $b)>{{ $b }}</option>@endforeach</select>@error('blood_group')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><x-form.input name="mobile_number" label="Mobile number" type="tel" :value="$member->mobile_number" inputmode="numeric" help="Digits only, 7-15 digits." /></div>
            <div class="col-md-6"><x-form.input name="emergency_contact" label="Emergency contact" :value="$member->emergency_contact" maxlength="100" /></div>
            <div class="col-12"><x-form.input name="address" label="Address" :value="$member->address" /></div>
            <div class="col-12"><x-form.input name="allergies" label="Known allergies" :value="$member->allergies" /></div>
        </div>
        <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Add family member' }}</button><a class="btn btn-outline-secondary" href="{{ $editing ? route('patient.family.show', $member) : route('patient.family.index') }}">Cancel</a></div>
    </form>
</div></div>
@endsection
