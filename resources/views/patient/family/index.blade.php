@extends('layouts.app')
@section('title', 'Family members')
@section('content')
<x-breadcrumbs :items="[['Dashboard', route('patient.dashboard')], ['Family', null]]" />
<div class="cc-page-header d-flex flex-wrap justify-content-between align-items-center gap-2"><div><h1 class="h3 mb-0">Family members</h1><p class="text-body-secondary mb-0">Book appointments for people in your family from your own account.</p></div>
    <a class="btn btn-primary" href="{{ route('patient.family.create') }}"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add family member</a></div>
<div class="form-check form-switch mb-3"><a class="text-decoration-none" href="{{ route('patient.family.index', $showRemoved ? [] : ['removed' => 1]) }}">{{ $showRemoved ? 'Hide removed members' : 'Show removed members' }}</a></div>
@if ($members->isEmpty())
    <div class="text-center text-body-secondary py-5"><i class="bi bi-people fs-1" aria-hidden="true"></i><p class="mt-2 mb-3">No family members yet.</p><a class="btn btn-primary" href="{{ route('patient.family.create') }}">Add your first family member</a></div>
@else
<div class="row g-3">@foreach ($members as $m)
    <div class="col-md-6 col-xl-4"><div class="card h-100 {{ $m->is_active ? '' : 'opacity-75' }}"><div class="card-body d-flex gap-3">
        <span class="cc-avatar flex-shrink-0" aria-hidden="true">{{ mb_strtoupper(mb_substr($m->full_name, 0, 1)) }}</span>
        <div class="flex-grow-1"><h2 class="h6 mb-1"><a class="stretched-link text-decoration-none" href="{{ route('patient.family.show', $m) }}">{{ $m->full_name }}</a> @unless($m->is_active)<span class="badge text-bg-secondary">Removed</span>@endunless</h2>
            <div class="small text-body-secondary">{{ $m->relationship }}@if($m->dob) &middot; {{ $m->dob->age }} yrs @endif @if($m->gender) &middot; {{ $m->gender }}@endif</div></div>
    </div></div></div>@endforeach</div>
<div class="mt-3">{{ $members->links() }}</div>
@endif
@endsection
