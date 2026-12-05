@extends('layouts.app')
@section('title', 'Front-desk checklist')
@section('content')
<h1 class="h3">Front-desk checklist</h1>
<p class="text-body-secondary">Appointment {{ $a->booking_code }} · {{ $a->familyMember?->full_name ?? $a->patient->full_name }} · {{ $a->appointment_date?->format('d M Y') }}</p>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
@if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
<p class="small text-body-secondary">Only administrative items are shown here. {{ $progress['completed'] }} done, {{ $progress['pending'] }} pending, {{ $progress['skipped'] }} skipped.</p>
@forelse ($items as $i)
    <div class="border rounded p-2 mb-2 d-flex flex-wrap justify-content-between gap-2">
        <div><span class="badge text-bg-{{ ['completed' => 'success', 'skipped' => 'secondary', 'pending' => 'warning'][$i->status] }}">{{ ucfirst($i->status) }}</span> {{ $i->item_text }}</div>
        <div class="d-flex gap-1">
            @if ($i->status !== 'completed')<form method="POST" action="{{ route('receptionist.checklist.status', $i) }}">@csrf<input type="hidden" name="status" value="completed"><button class="btn btn-sm btn-outline-success" type="submit">Complete</button></form>@endif
            @if ($i->status !== 'pending')<form method="POST" action="{{ route('receptionist.checklist.status', $i) }}">@csrf<input type="hidden" name="status" value="pending"><button class="btn btn-sm btn-outline-secondary" type="submit">Reopen</button></form>@endif
            @if ($i->status === 'pending')<form method="POST" action="{{ route('receptionist.checklist.status', $i) }}" class="d-flex gap-1">@csrf<input type="hidden" name="status" value="skipped"><label class="visually-hidden" for="s{{ $i->id }}">Reason</label><input id="s{{ $i->id }}" class="form-control form-control-sm" name="reason" placeholder="Reason to skip" minlength="5" maxlength="250" required><button class="btn btn-sm btn-outline-secondary" type="submit">Skip</button></form>@endif
        </div>
    </div>
@empty <p class="text-body-secondary">No administrative items.</p>
@endforelse
@endsection
