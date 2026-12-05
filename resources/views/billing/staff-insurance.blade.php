@extends('layouts.app')
@section('title', 'Patient insurance')
@section('content')
<h1 class="h3">Insurance - {{ $patient->full_name }}</h1><p class="small text-body-secondary">Read-only, masked view for billing. ClinicConnect does not verify coverage with insurers.</p>
@if ($profiles->isEmpty())<p class="text-body-secondary">No active policies on file.</p>@else<ul class="list-group">@foreach ($profiles as $p)<li class="list-group-item"><strong>{{ $p->provider }}</strong> @if ($p->is_primary)<span class="badge text-bg-primary">Primary</span>@endif<br><span class="small">Policy {{ $p->maskedPolicyNumber() }} &middot; {{ $p->policy_type }}@if ($p->valid_until) &middot; valid until {{ \Illuminate\Support\Carbon::parse($p->valid_until)->format('d M Y') }}@endif @if ($p->coverage_percent) &middot; {{ rtrim(rtrim($p->coverage_percent, '0'), '.') }}% coverage @endif</span></li>@endforeach</ul>@endif
@endsection
