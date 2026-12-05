@extends('layouts.app')
@section('title', 'Grant consent')
@section('content')
<x-breadcrumbs :items="[['Consent vault', route('patient.consents.index')], ['Grant consent', null]]" />
<h1 class="h4">Grant consent</h1>
<form method="POST" action="{{ route('patient.consents.store') }}" data-loading class="card card-body" style="max-width:640px">@csrf
    <div class="mb-3"><label class="form-label" for="purpose">Purpose</label><select id="purpose" name="purpose" class="form-select @error('purpose') is-invalid @enderror" required>@foreach (\App\Services\PatientExtras\ConsentService::PURPOSES as $k => $l)<option value="{{ $k }}" @selected(old('purpose') === $k)>{{ $l }}</option>@endforeach</select>@error('purpose')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="mb-3"><label class="form-label" for="recipient_doctor_id">Recipient doctor</label><select id="recipient_doctor_id" name="recipient_doctor_id" class="form-select @error('recipient_doctor_id') is-invalid @enderror" required><option value="">Choose a doctor</option>@foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) old('recipient_doctor_id') === $d->id)>Dr. {{ $d->full_name }}</option>@endforeach</select>@error('recipient_doctor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <fieldset class="mb-3"><legend class="form-label fs-6">Information to share</legend>@foreach (\App\Services\PatientExtras\ConsentService::CATEGORIES as $k => $l)<div class="form-check"><input class="form-check-input" type="checkbox" name="categories[]" value="{{ $k }}" id="c_{{ $k }}" @checked(in_array($k, old('categories', [])))><label class="form-check-label" for="c_{{ $k }}">{{ $l }}</label></div>@endforeach @error('categories')<div class="text-danger small">{{ $message }}</div>@enderror</fieldset>
    <x-form.input name="expires_at" label="Expires on (optional)" type="date" />
    <p class="small text-body-secondary">Only the categories you tick are covered. Nothing else is shared, and you can withdraw at any time.</p>
    <div><button class="btn btn-primary" type="submit">Grant consent</button> <a class="btn btn-link" href="{{ route('patient.consents.index') }}">Cancel</a></div>
</form>
@endsection
