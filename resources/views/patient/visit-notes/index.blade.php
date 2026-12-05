@extends('layouts.app')
@section('title', 'Visit notes')
@section('content')
<h1 class="h3">Visit notes from your doctors</h1>
<p class="text-body-secondary">Notes your doctor chose to share with you. They are not your full medical record.</p>
@forelse ($notes as $n)
<a class="d-block border rounded p-3 mb-2 text-decoration-none" href="{{ route('patient.visit-notes.show', $n->id) }}">
    <div class="fw-semibold">{{ $n->published_title }}</div>
    <div class="small text-body-secondary">For {{ $n->familyMember?->full_name ?? 'you' }} · Dr. {{ $n->doctor?->full_name }} · {{ $n->appointment?->appointment_date?->format('d M Y') }}</div></a>
@empty <p class="text-body-secondary">Your doctors have not shared any visit notes yet.</p>
@endforelse
{{ $notes->links() }}
@endsection
