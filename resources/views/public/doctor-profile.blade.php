@extends('layouts.app')
@php($shownName = preg_replace('/^\s*dr\.?\s+/i', '', (string) $profile['name']))
@section('title', 'Dr. '.$shownName)
@section('content')
<meta name="robots" content="noindex, nofollow">
<div class="row justify-content-center"><div class="col-lg-8">
    <div class="card"><div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h1 class="h3 mb-0">Dr. {{ $shownName }}</h1>
            <x-verification-badge :state="$verified ? 'VERIFIED' : 'PENDING'" :public="true" />
        </div>
        <p class="text-body-secondary">{{ $profile['specialization'] }}@if ($profile['qualification']) &middot; {{ $profile['qualification'] }}@endif</p>
        <dl class="row">
            @if ($profile['experience_years'])<dt class="col-sm-4">Experience</dt><dd class="col-sm-8">{{ $profile['experience_years'] }} years</dd>@endif
            @if ($profile['languages'])<dt class="col-sm-4">Languages</dt><dd class="col-sm-8">{{ $profile['languages'] }}</dd>@endif
        </dl>
        @if ($profile['bio'])<p>{{ $profile['bio'] }}</p>@endif
        <h2 class="h5 mt-4">Practises at</h2>
        @foreach ($clinics as $c)
            <div class="border-top py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div><strong>{{ $c->name }}</strong><br><span class="small text-body-secondary">{{ collect([$c->area_name, $c->city?->name, $c->state?->name])->filter()->implode(', ') }}</span></div>
                <a class="btn btn-sm btn-primary" href="{{ route('clinics.show', $c->id) }}">View clinic &amp; book</a>
            </div>
        @endforeach
    </div></div>
</div></div>
@endsection
