@extends('layouts.app')
@section('title', 'Second-opinion request')
@section('content')
<x-breadcrumbs :items="[['Second opinions', route('doctor.second-opinions.index')], ['Request #'.$r->id, null]]" />
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<div class="card mb-3"><div class="card-body"><div class="d-flex justify-content-between"><h1 class="h4">{{ $r->patient?->full_name }}</h1><x-status-badge :status="$r->status" /></div><p style="white-space:pre-wrap">{{ $r->patient_note }}</p>
<p class="small text-body-secondary">Records the patient chose to share: {{ $selected->map(fn ($n, $t) => $n.' '.$t)->implode(', ') ?: 'none' }}. Access is limited to this request and checked against the patient's consent every time.</p>
@if ($r->status === 'PENDING')<form method="POST" action="{{ route('doctor.second-opinions.accept', $r) }}" class="d-inline" data-loading>@csrf<button class="btn btn-success" type="submit">Accept</button></form>
<form method="POST" action="{{ route('doctor.second-opinions.decline', $r) }}" class="d-inline" data-confirm="Decline this request?">@csrf<button class="btn btn-outline-danger" type="submit">Decline</button></form>@endif</div></div>
@if ($records)
<div class="card mb-3"><div class="card-body"><h2 class="h5">Shared records</h2>
@foreach ($records['appointments'] as $x)<p class="mb-1">Visit {{ $x['date'] }} ({{ $x['status'] }})</p>@endforeach
@foreach ($records['diagnoses'] as $x)<p class="mb-1"><strong>Diagnosis:</strong> {{ $x['text'] }}</p>@endforeach
@foreach ($records['prescriptions'] as $x)<p class="mb-1"><strong>Prescription {{ $x['date'] }}:</strong> {{ implode('; ', $x['items']) }}</p>@endforeach
@foreach ($records['vitals'] as $x)<p class="mb-1"><strong>Vitals:</strong> BP {{ $x['bp'] }}, pulse {{ $x['pulse'] }}, SpO2 {{ $x['spo2'] }}</p>@endforeach</div></div>
<form method="POST" action="{{ route('doctor.second-opinions.respond', $r) }}" data-loading class="card card-body">@csrf<label class="form-label" for="opinion_text">Your written opinion</label><textarea id="opinion_text" name="opinion_text" rows="6" maxlength="8000" class="form-control @error('opinion_text') is-invalid @enderror" required>{{ old('opinion_text') }}</textarea>@error('opinion_text')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="mt-3"><button class="btn btn-primary" type="submit">Send opinion</button></div></form>
@elseif ($r->status === 'REVIEWED')<div class="card card-body"><h2 class="h5">Your opinion</h2><div style="white-space:pre-wrap">{{ $r->opinion_text }}</div></div>@endif
@endsection
