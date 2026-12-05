@extends('layouts.app')
@section('title', 'Shared history')
@section('content')
<h1 class="h3 mb-1">{{ $patient->full_name }} <small class="text-body-secondary">{{ $patient->patient_code }}</small></h1>
<div class="alert alert-info small" role="note">Shared by the patient under consent #{{ $consent->id }} @if ($consent->expires_at) until {{ $consent->expires_at->format('d M Y H:i') }}@endif. Only the categories the patient allowed are shown: {{ implode(', ', $categories) }}. Each row shows the clinic that recorded it. This view has been logged.</div>
@php($labels = ['appointment' => 'Visits', 'diagnosis' => 'Diagnoses', 'prescription' => 'Prescriptions', 'vital' => 'Vitals'])
@foreach ($categories as $cat)
<section class="mb-4" aria-labelledby="cc-{{ $cat }}"><h2 class="h5" id="cc-{{ $cat }}">{{ $labels[$cat] }}</h2>
@php($rows = $sections[$cat] ?? [])
@if (count($rows) === 0)<p class="text-body-secondary">Nothing recorded at participating clinics.</p>@else
<div class="table-responsive" tabindex="0" role="region" aria-label="{{ $labels[$cat] }}"><table class="table table-sm align-middle"><caption class="visually-hidden">{{ $labels[$cat] }}</caption>
<thead><tr><th scope="col">Record date</th><th scope="col">Source clinic</th><th scope="col">Details</th></tr></thead><tbody>
@foreach ($rows as $r)
<tr><td class="text-nowrap">{{ $r['date'] ?? '—' }}</td><td>{{ $r['source_clinic'] }}</td><td>
@if ($cat === 'appointment')Dr. {{ $r['doctor'] }} · {{ $r['status'] }}
@elseif ($cat === 'diagnosis'){{ $r['text'] }}@if ($r['icd']) <span class="text-body-secondary">({{ $r['icd'] }})</span>@endif @if ($r['primary'])<span class="badge text-bg-light border">Primary</span>@endif
@elseif ($cat === 'prescription')Dr. {{ $r['doctor'] }} · {{ $r['status'] }}: {{ implode(', ', $r['medicines']) }}
@else BP {{ $r['bp'] ?? '—' }} · Pulse {{ $r['pulse'] ?? '—' }} · Temp {{ $r['temp_f'] ?? '—' }}°F · SpO₂ {{ $r['spo2'] ?? '—' }} · Wt {{ $r['weight'] ?? '—' }} kg @endif
</td></tr>
@endforeach</tbody></table></div>@endif
</section>
@endforeach
<p class="small text-body-secondary">Consultation notes, allergies, documents and messages are never part of shared history. This information is for your clinical review only.</p>
<a href="{{ route('doctor.cross-clinic.index') }}">&larr; Back</a>
@endsection
