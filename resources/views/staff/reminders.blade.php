@extends('layouts.app')
@section('title', 'Reminders')
@section('content')
<h1 class="h3">Reminders</h1>
<div class="alert alert-info small" role="note">Statuses are honest: <strong>Queued</strong> = handed to the mail queue, <strong>Sent</strong> = accepted by the mail server, <strong>Failed</strong> = could not be sent. “Sent” does not prove the patient received or read it.</div>
<section aria-labelledby="t-h" class="mb-4"><h2 id="t-h" class="h5">Follow-up calls needed <span class="badge text-bg-warning">{{ $tasks->count() }}</span></h2>
<ul class="list-group">
@forelse ($tasks as $t)
    @php($a = $t->appointment)
    <li class="list-group-item"><div class="d-flex flex-wrap justify-content-between gap-2">
        <div><strong>{{ $a->patient->full_name }}</strong> &middot; Dr. {{ $a->doctor->full_name }} &middot; {{ \Carbon\Carbon::parse($a->appointment_date)->format('d M') }} {{ substr($a->appointment_time, 0, 5) }} <x-status-badge :status="$t->task_status" /><br><span class="small text-body-secondary">Not confirmed. {{ $t->task_note }}</span></div>
        @if ($role === 'receptionist' || app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor(auth()->user()))
        <form class="d-flex gap-2 align-items-center flex-wrap" method="POST" action="{{ desk_route('reminders.task', $t) }}" data-loading>@csrf
            <label class="visually-hidden" for="n{{ $t->id }}">Note</label><input class="form-control form-control-sm" id="n{{ $t->id }}" name="note" maxlength="255" placeholder="Note (optional)">
            <button class="btn btn-sm btn-outline-primary" name="status" value="CALLED" type="submit">Mark called</button><button class="btn btn-sm btn-success" name="status" value="RESOLVED" type="submit">Resolve</button>
        </form>@endif
    </div></li>
@empty
    <li class="list-group-item text-body-secondary">No open follow-up tasks.</li>
@endforelse
</ul></section>
@if ($failed->count())
<section aria-labelledby="f-h" class="mb-4"><h2 id="f-h" class="h5">Failed e-mails</h2><ul class="list-group">@foreach ($failed as $d)<li class="list-group-item d-flex justify-content-between gap-2"><span class="small">Delivery #{{ $d->id }} failed after {{ $d->attempts }} attempt(s)</span>@if ($role === 'receptionist' || app(\App\Services\Clinics\FrontDesk::class)->isDeskDoctor(auth()->user()))<form method="POST" action="{{ desk_route('reminders.retry', $d->subject_id) }}" data-loading>@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Retry</button></form>@endif</li>@endforeach</ul></section>
@endif
<section aria-labelledby="h-h"><h2 id="h-h" class="h5">Reminder history</h2>
<div class="table-responsive"><table class="table table-sm align-middle"><caption class="visually-hidden">Reminders and their delivery status</caption>
<thead><tr><th scope="col">Appointment</th><th scope="col">Kind</th><th scope="col">Status</th><th scope="col">Channels</th><th scope="col">Confirmed</th></tr></thead><tbody>
@forelse ($history as $r)
    <tr><td>{{ $r->appointment->patient->full_name }}<br><span class="small text-body-secondary">{{ \Carbon\Carbon::parse($r->appointment->appointment_date)->format('d M') }} {{ substr($r->appointment->appointment_time, 0, 5) }}</span></td>
    <td>{{ ucfirst(strtolower($r->kind)) }}</td><td><x-status-badge :status="$r->status" />@if ($r->skip_reason)<br><span class="small text-body-secondary">{{ $r->skip_reason }}</span>@endif</td>
    <td class="small">@foreach ($deliveries[$r->id] ?? [] as $d){{ ucfirst(strtolower($d->channel)) }}: {{ ucfirst(strtolower($d->status)) }}@if (! $loop->last), @endif @endforeach</td>
    <td>{{ $r->acknowledged_at ? 'Yes' : '—' }}</td></tr>
@empty
    <tr><td colspan="5" class="text-body-secondary">No reminders yet.</td></tr>
@endforelse
</tbody></table></div>{{ $history->links() }}</section>
@endsection
