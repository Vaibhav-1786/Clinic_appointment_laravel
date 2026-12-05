@extends('layouts.app')
@section('title', __('clinic.settings_title'))
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ __('clinic.settings_title') }}</h1>
    <a class="btn btn-outline-primary" href="{{ route('doctor.dashboard') }}">{{ __('nav.dashboard') }}</a>
</div>
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if (! $clinic)
    <div class="alert alert-warning" role="status">{{ __('clinic.not_member') }}</div>
@else
<div class="card"><div class="card-body">
    <p class="text-body-secondary mb-3">{{ __('clinic.applies_to', ['clinic' => $clinic->name, 'count' => $doctorCount]) }}</p>
    <form method="POST" action="{{ route('doctor.settings.receptionist') }}" data-loading>
        @csrf @method('PUT')
        <fieldset>
            <legend class="h5">{{ __('clinic.question') }}</legend>
            <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="requires_receptionist" id="rr-yes" value="yes" @checked($requires)>
                <label class="form-check-label" for="rr-yes"><strong>{{ __('clinic.yes') }}</strong> <span class="text-body-secondary">- {{ __('clinic.yes_help') }}</span></label>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="radio" name="requires_receptionist" id="rr-no" value="no" @checked(! $requires)>
                <label class="form-check-label" for="rr-no"><strong>{{ __('clinic.no') }}</strong> <span class="text-body-secondary">- {{ __('clinic.no_help') }}</span></label>
            </div>
        </fieldset>
        <div class="alert alert-info small" role="note">{{ __('clinic.safe_switch', ['count' => $receptionistCount]) }}</div>
        <button class="btn btn-primary" type="submit">{{ __('clinic.save') }}</button>
    </form>
</div></div>
@endif
@endsection
