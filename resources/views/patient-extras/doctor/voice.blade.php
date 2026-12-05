@extends('layouts.app')
@section('title', 'Patient voice messages')
@section('content')
<h1 class="h3">Patient voice messages</h1>
<x-disclaimer text="Only messages attached to your own appointments at this clinic are listed. Recordings are not transcribed." />
@forelse ($messages as $m)<div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2"><div><strong>{{ $m->appointment->patient?->full_name }}</strong><div class="small text-body-secondary">{{ $m->created_at->format('d M Y H:i') }} &middot; visit {{ $m->appointment->appointment_date->format('d M Y') }}</div></div><audio controls preload="none" src="{{ route('voice.stream', $m) }}" aria-label="Voice message {{ $m->id }}"></audio></div></div>@empty<p class="text-body-secondary">No voice messages.</p>@endforelse
{{ $messages->links() }}
@endsection
