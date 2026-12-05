@extends('layouts.app')
@section('title', 'Voice messages')
@section('content')
<h1 class="h3">Voice messages</h1>
<x-disclaimer text="Recordings are stored privately and can be played only by you and the doctor of that appointment. They are not transcribed. Do not use voice messages for emergencies." />
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<form method="POST" action="{{ route('patient.voice.store') }}" enctype="multipart/form-data" class="card card-body mb-4" style="max-width:640px" data-loading data-voice-recorder>@csrf
    <div class="mb-3"><label class="form-label" for="appointment_id">Appointment</label><select id="appointment_id" name="appointment_id" class="form-select @error('appointment_id') is-invalid @enderror" required><option value="">Select</option>@foreach ($appointments as $a)<option value="{{ $a->id }}">{{ $a->appointment_date->format('d M Y') }} - Dr. {{ $a->doctor?->full_name }}</option>@endforeach</select></div>
    <div class="mb-2 d-flex gap-2 align-items-center"><button type="button" class="btn btn-outline-danger" data-voice-start><i class="bi bi-mic" aria-hidden="true"></i> Start recording</button><button type="button" class="btn btn-outline-secondary" data-voice-stop disabled>Stop</button><span class="recording-dot" aria-hidden="true"></span></div>
    <p class="small mb-2" role="status" aria-live="polite" data-voice-status></p>
    <div class="mb-3"><label class="form-label" for="audio">Or choose an audio file (webm, ogg, mp3, m4a, wav; max {{ $maxMb }} MB, {{ $maxSeconds }} s)</label><input id="audio" type="file" name="audio" class="form-control @error('audio') is-invalid @enderror" accept="audio/*" required>@error('audio')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <input type="hidden" name="duration" value="{{ old('duration', 1) }}">
    <div><button class="btn btn-primary" type="submit">Send</button></div>
</form>
@forelse ($messages as $m)
<div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2"><div><strong>{{ $m->appointment->appointment_date->format('d M Y') }}</strong> - Dr. {{ $m->appointment->doctor?->full_name }}<div class="small text-body-secondary">{{ $m->created_at->format('d M H:i') }} &middot; {{ intdiv((int) $m->audio_duration_seconds, 60) }}:{{ str_pad((string) ((int) $m->audio_duration_seconds % 60), 2, '0', STR_PAD_LEFT) }}</div></div>
@if ($m->audio_deleted_at)<span class="badge text-bg-secondary">Deleted</span>@else<audio controls preload="none" src="{{ route('voice.stream', $m) }}" aria-label="Voice message {{ $m->id }}"></audio>
<form method="POST" action="{{ route('patient.voice.destroy', $m) }}" data-confirm="Delete this voice message?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Delete</button></form>@endif</div></div>
@empty<p class="text-body-secondary">No voice messages yet.</p>@endforelse
{{ $messages->links() }}
@endsection
