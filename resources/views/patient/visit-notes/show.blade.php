@extends('layouts.app')
@section('title', $note->published_title)
@section('content')
<h1 class="h3">{{ $note->published_title }}</h1>
<p class="small text-body-secondary">For {{ $note->familyMember?->full_name ?? 'you' }} · Dr. {{ $note->doctor?->full_name }} · visit {{ $note->appointment?->appointment_date?->format('d M Y') }} · shared {{ $note->published_at?->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}</p>
<div class="card"><div class="card-body" style="white-space: pre-line">{{ $note->published_body }}</div></div>
<p class="small text-body-secondary mt-3">This note was written for you by your doctor. It is general information, not an emergency service. If you are worried about your health, contact your doctor.</p>
<a href="{{ route('patient.visit-notes.index') }}">&larr; All visit notes</a>
@endsection
