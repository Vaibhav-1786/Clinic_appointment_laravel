@extends('layouts.app')
@section('title', $clinic->name)
@section('content')
<x-breadcrumbs :items="[[__('common.home'), route('home')], [__('nav.find_clinics'), route('clinics.index', array_filter(['state_id' => $clinic->state_id, 'city_id' => $clinic->city_id]))], [$clinic->name, null]]" />
<div class="cc-page-header"><h1 class="h3 mb-1">{{ $clinic->name }}</h1>
    <p class="text-body-secondary mb-0"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>{{ collect([$clinic->area_label, $clinic->city?->name, $clinic->state?->name])->filter()->implode(', ') }}</p></div>
<div class="row g-4">
    <div class="col-lg-5"><div class="card"><div class="card-body">
        <h2 class="h5">{{ __('clinics.info') }}</h2>
        <dl class="row mb-0">
            @if ($clinic->type)<dt class="col-sm-4">{{ __('clinics.type') }}</dt><dd class="col-sm-8">{{ $clinic->type }}</dd>@endif
            <dt class="col-sm-4">{{ __('clinics.address') }}</dt><dd class="col-sm-8">{{ $clinic->address ?: '—' }}@if($clinic->pincode), {{ $clinic->pincode }}@endif</dd>
            <dt class="col-sm-4">{{ __('clinics.phone') }}</dt><dd class="col-sm-8">{{ $clinic->contact_number ?: '—' }}</dd>
            @if ($clinic->email)<dt class="col-sm-4">{{ __('common.email') }}</dt><dd class="col-sm-8">{{ $clinic->email }}</dd>@endif
            @if ($clinic->website)<dt class="col-sm-4">{{ __('clinics.website') }}</dt><dd class="col-sm-8">{{ $clinic->website }}</dd>@endif
            <dt class="col-sm-4">{{ __('clinics.hours') }}</dt><dd class="col-sm-8">@if($clinic->opening_time && $clinic->closing_time){{ substr($clinic->opening_time, 0, 5) }}&ndash;{{ substr($clinic->closing_time, 0, 5) }}@else — @endif @if($clinic->working_days)<br><span class="small text-body-secondary">{{ $clinic->working_days }}</span>@endif</dd>
            @if ($clinic->emergency_service)<dt class="col-sm-4">{{ __('clinics.emergency') }}</dt><dd class="col-sm-8"><span class="badge text-bg-danger">{{ __('clinics.emergency_service') }}</span> {{ $clinic->emergency_contact }}</dd>@endif
            @if ($clinic->facilities)<dt class="col-sm-4">{{ __('clinics.facilities') }}</dt><dd class="col-sm-8">{{ $clinic->facilities }}</dd>@endif
        </dl>
        @if ($clinic->about)<hr><p class="mb-0">{{ $clinic->about }}</p>@endif
    </div></div></div>
    <div class="col-lg-7"><div class="card"><div class="card-body">
        <h2 class="h5">{{ __('clinics.doctors') }}</h2>
        @forelse ($doctors as $d)
            <div class="d-flex justify-content-between align-items-center border-top py-3 flex-wrap gap-2">
                <div><strong>Dr. {{ $d->full_name }}</strong> <x-verification-badge :state="$d->verified ? 'VERIFIED' : 'PENDING'" :public="true" /><br><span class="small text-body-secondary">{{ $d->specialization }}@if($d->qualification) &middot; {{ $d->qualification }}@endif @if($d->experience_years) &middot; {{ $d->experience_years }} yrs @endif </span><br><span class="small"><i class="bi bi-currency-rupee" aria-hidden="true"></i>Consultation fee at {{ $clinic->name }}: <strong>{{ \App\Services\Clinics\DoctorFeeService::label($d->consultation_fee) }}</strong></span></div>
                @auth @if (auth()->user()->role === 'patient')<a class="btn btn-sm btn-primary" href="{{ route('patient.appointments.create', ['clinic_id' => $clinic->id, 'doctor_id' => $d->id]) }}">{{ __('common.book') }}</a>@endif
                @else<a class="btn btn-sm btn-outline-primary" href="{{ route('login.show', 'patient') }}">{{ __('clinics.login_to_book') }}</a>@endauth
            </div>
        @empty<p class="text-body-secondary mb-0">{{ __('clinics.no_doctors') }}</p>@endforelse
        @if ($doctors->isNotEmpty())<p class="small text-body-secondary border-top pt-3 mb-0">{{ \App\Services\Clinics\DoctorFeeService::DISCLAIMER }}</p>@endif
    </div></div></div>
</div>
@endsection
