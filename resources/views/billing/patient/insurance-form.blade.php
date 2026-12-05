@extends('layouts.app')
@section('title', $profile->exists ? 'Edit policy' : 'Add policy')
@section('content')
<x-breadcrumbs :items="[['Insurance', route('patient.insurance.index')], [$profile->exists ? 'Edit policy' : 'Add policy', null]]" />
<h1 class="h3">{{ $profile->exists ? 'Edit policy' : 'Add policy' }}</h1>
@if ($errors->any())<div class="alert alert-danger" role="alert">Please fix the highlighted fields.</div>@endif
<form method="POST" action="{{ $profile->exists ? route('patient.insurance.update', $profile) : route('patient.insurance.store') }}" class="row g-3" style="max-width:760px" data-loading>@csrf @if ($profile->exists) @method('PUT') @endif
    <div class="col-md-6"><x-form.input name="provider" label="Insurance provider" :required="true" :value="$profile->provider" maxlength="150" /></div>
    <div class="col-md-6"><x-form.input name="policy_number" label="Policy number" :required="true" :value="$profile->policy_number" maxlength="100" autocomplete="off" /></div>
    <div class="col-md-6"><x-form.input name="member_id" label="Member ID (optional)" :value="$profile->member_id" maxlength="100" autocomplete="off" /></div>
    <div class="col-md-6"><x-form.input name="policy_holder_name" label="Policy holder name (optional)" :value="$profile->policy_holder_name" maxlength="150" /></div>
    <div class="col-md-6"><label class="form-label" for="policy_type">Policy type</label><select id="policy_type" name="policy_type" class="form-select @error('policy_type') is-invalid @enderror">@foreach ($types as $t)<option @selected(old('policy_type', $profile->policy_type) === $t)>{{ $t }}</option>@endforeach</select>@error('policy_type')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-md-6"><label class="form-label" for="family_member_id">Covers</label><select id="family_member_id" name="family_member_id" class="form-select"><option value="">Me</option>@foreach ($family as $f)<option value="{{ $f->id }}" @selected((int) old('family_member_id', $profile->family_member_id) === $f->id)>{{ $f->full_name }}</option>@endforeach</select></div>
    <div class="col-md-6"><x-form.input name="valid_from" type="date" label="Valid from" :value="$profile->valid_from ? \Illuminate\Support\Carbon::parse($profile->valid_from)->toDateString() : null" /></div>
    <div class="col-md-6"><x-form.input name="valid_until" type="date" label="Valid until" :value="$profile->valid_until ? \Illuminate\Support\Carbon::parse($profile->valid_until)->toDateString() : null" /></div>
    <div class="col-md-6"><x-form.input name="sum_insured" label="Sum insured (₹, optional)" inputmode="decimal" :value="$profile->sum_insured" /></div>
    <div class="col-md-6"><x-form.input name="coverage_percent" label="Coverage % (optional)" inputmode="decimal" :value="$profile->coverage_percent" /></div>
    <div class="col-12"><label class="form-label" for="coverage_details">Coverage notes (optional)</label><textarea id="coverage_details" name="coverage_details" class="form-control" rows="3" maxlength="2000">{{ old('coverage_details', $profile->coverage_details) }}</textarea></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="is_primary" name="is_primary" value="1" @checked(old('is_primary', $profile->is_primary))><label class="form-check-label" for="is_primary">Make this my primary policy</label></div></div>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit">Save</button><a class="btn btn-outline-secondary" href="{{ route('patient.insurance.index') }}">Cancel</a></div>
</form>
@endsection
