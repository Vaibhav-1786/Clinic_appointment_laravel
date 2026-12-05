@extends('layouts.app')
@section('title', __('clinics.find_title'))
@section('content')
<x-breadcrumbs :items="[[__('common.home'), route('home')], [__('nav.find_clinics'), null]]" />
<div class="cc-page-header"><h1 class="h3 mb-1">{{ __('clinics.find_title') }}</h1><p class="text-body-secondary mb-0">{{ __('clinics.find_intro') }}</p></div>
<form method="GET" action="{{ route('clinics.index') }}" class="card card-body mb-4" role="search" aria-label="{{ __('clinics.filters') }}" data-clinic-filters
      data-cities-url="{{ route('locations.cities') }}">
    <div class="row g-2 align-items-end">
@if ($patientCity)
        {{-- Signed-in patient: the profile city is the fixed scope (enforced again on the server); no state/city pickers. --}}
        <div class="col-12 col-lg-4"><span class="form-label d-block">{{ __('auth.city') }}</span><div class="form-control-plaintext fw-semibold"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ $patientCity->name }}, {{ $patientCity->state?->name }} <a class="small fw-normal ms-2" href="{{ route('patient.profile.edit') }}">Change city in your profile</a></div></div>
        @else
        <div class="col-6 col-lg-2"><label class="form-label" for="state_id">{{ __('auth.state') }}</label>
            <select id="state_id" name="state_id" class="form-select"><option value="">{{ __('clinics.all_states') }}</option>@foreach ($states as $s)<option value="{{ $s->id }}" @selected((int) ($filters['state_id'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-6 col-lg-2"><label class="form-label" for="city_id">{{ __('auth.city') }}</label>
            <select id="city_id" name="city_id" class="form-select" @disabled($cities->isEmpty())><option value="">{{ $cities->isEmpty() ? __('clinics.choose_state_first') : __('clinics.all_cities') }}</option>@foreach ($cities as $c)<option value="{{ $c->id }}" @selected((int) ($filters['city_id'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-6 col-lg-2"><label class="form-label" for="area_name">{{ __('auth.area') }}</label>
            <input id="area_name" name="area_name" type="text" maxlength="150" class="form-control" value="{{ $filters['area_name'] ?? '' }}"></div>
        <div class="col-6 col-lg-2"><label class="form-label" for="specialization">{{ __('clinics.specialty') }}</label>
            <select id="specialization" name="specialization" class="form-select"><option value="">{{ __('clinics.any') }}</option>@foreach ($specializations as $sp)<option @selected(($filters['specialization'] ?? '') === $sp)>{{ $sp }}</option>@endforeach</select></div>
        <div class="col-12 col-lg-2"><label class="form-label" for="q">{{ __('clinics.name_or_address') }}</label><input id="q" name="q" class="form-control" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('clinics.placeholder_name') }}"></div>
        <div class="col-12 col-lg-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>{{ __('common.search') }}</button><a class="btn btn-outline-secondary" href="{{ route('clinics.index') }}">{{ __('common.reset') }}</a></div>
    </div>
    @if ($errors->any())<div class="text-danger small mt-2" role="alert">{{ $errors->first() }}</div>@endif
</form>
<p class="text-body-secondary" role="status">{{ trans_choice('clinics.found', $clinics->total(), ['count' => $clinics->total()]) }}</p>
@if ($patientCity)<p class="small text-body-secondary mt-n2">Showing approved clinics and hospitals in {{ $patientCity->name }} only. Consultation fees are set by each doctor; the final invoice may include additional approved services, taxes or other applicable charges.</p>@endif
@if ($clinics->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-hospital fs-1" aria-hidden="true"></i><p class="mt-2 mb-3">{{ __('clinics.none') }}</p><a class="btn btn-outline-primary" href="{{ route('clinics.index') }}">{{ __('clinics.clear_filters') }}</a></div>
@else
<div class="row g-3">
    @foreach ($clinics as $c)
        <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-body d-flex flex-column">
            <h2 class="h5"><a class="stretched-link text-decoration-none" href="{{ route('clinics.show', $c->id) }}">{{ $c->name }}</a></h2>
            <p class="text-body-secondary small mb-2"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ collect([$c->area_label, $c->city?->name, $c->state?->name])->filter()->implode(', ') }}</p>
            @if ($c->address)<p class="small mb-2">{{ \Illuminate\Support\Str::limit($c->address, 90) }}</p>@endif
            <div class="mt-auto">
                @foreach (array_slice($c->specializations, 0, 4) as $sp)<span class="badge text-bg-light border me-1">{{ $sp }}</span>@endforeach
                <div class="small text-body-secondary mt-2">{{ __('clinics.doctors_count', ['count' => $c->publicDoctors->count()]) }} @if($c->opening_time && $c->closing_time)&middot; {{ substr($c->opening_time, 0, 5) }}&ndash;{{ substr($c->closing_time, 0, 5) }}@endif</div>
                    @foreach ($c->publicDoctors->take(3) as $d)<div class="small text-body-secondary">Dr. {{ $d->full_name }} &middot; {{ \App\Services\Clinics\DoctorFeeService::label($d->consultation_fee) }}</div>@endforeach
            </div>
        </div></div></div>
    @endforeach
</div>
<div class="mt-3">{{ $clinics->links() }}</div>
@endif
@endsection
