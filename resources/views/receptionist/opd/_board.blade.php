@php($rt = \App\Services\Queue\OpdQueueService::transitionsFor(auth()->user()))
<section aria-labelledby="tok-h" class="mb-4">
    <h2 id="tok-h" class="h5">Token queue <span class="badge text-bg-secondary">{{ $entries->count() }}</span></h2>
    <div class="table-responsive">
    <table class="table table-sm align-middle">
        <caption class="visually-hidden">Today's OPD tokens, ordered by doctor then token number</caption>
        <thead><tr><th scope="col">Token</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Notes</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        @forelse ($entries as $e)
            <tr>
                <th scope="row"><a href="{{ desk_route('opd.show', $e) }}">{{ $e->tokenLabel() }}</a></th>
                <td>{{ $e->displayName() }} @if ($e->appointment_id === null)<span class="badge text-bg-warning">Unbooked walk-in</span>@endif</td>
                <td>Dr. {{ $e->doctor?->full_name }}</td>
                <td><x-status-badge :status="$e->status" /></td>
                <td>{{ $e->priorityLabel() }}</td>
                <td class="small">@if ($e->late_minutes)<span class="badge text-bg-light border">Late {{ $e->late_minutes }} min</span> @endif{{ $e->visit_reason }}</td>
                <td class="text-nowrap">
                    @foreach ($rt[$e->status] ?? [] as $to)
                        <form class="d-inline" method="POST" action="{{ desk_route('opd.status', $e) }}" data-loading @if (in_array($to, ['Cancelled', 'No Show'], true)) data-confirm="Mark token {{ $e->tokenLabel() }} as {{ $to }}?" @endif>@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="btn btn-sm btn-outline-secondary" type="submit">{{ $to === 'Waiting' ? 'Re-queue' : ($to === 'Skipped' ? 'Skip' : $to) }}</button></form>
                    @endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-body-secondary">No tokens match. Check patients in or add a walk-in.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</section>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card h-100"><div class="card-header fw-semibold">Checked in, no token yet <span class="badge text-bg-warning">{{ $untokened->count() }}</span></div>
        <ul class="list-group list-group-flush">
        @forelse ($untokened as $a)
            <li class="list-group-item d-flex justify-content-between gap-2"><div><strong>{{ substr($a->appointment_time, 0, 5) }}</strong> {{ $a->patient->full_name }}<br><span class="small text-body-secondary">Dr. {{ $a->doctor->full_name }} &middot; {{ $a->booking_code }}</span></div>
                <form method="POST" action="{{ desk_route('opd.check-in', $a) }}" data-loading>@csrf<button class="btn btn-sm btn-primary" type="submit">Issue token</button></form></li>
        @empty
            <li class="list-group-item text-body-secondary">Everyone checked in has a token.</li>
        @endforelse
        </ul></div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100"><div class="card-header fw-semibold">Expected today <span class="badge text-bg-primary">{{ $upcoming->count() }}</span></div>
        <ul class="list-group list-group-flush">
        @forelse ($upcoming as $a)
            <li class="list-group-item">
                <form class="d-flex justify-content-between align-items-center gap-2 flex-wrap" method="POST" action="{{ desk_route('opd.check-in', $a) }}" data-loading>@csrf
                    <div><strong>{{ substr($a->appointment_time, 0, 5) }}</strong> {{ $a->patient->full_name }}<br><span class="small text-body-secondary">Dr. {{ $a->doctor->full_name }} &middot; {{ $a->booking_code }}</span></div>
                    <div class="d-flex gap-2 align-items-center">
                        <label class="visually-hidden" for="pr-{{ $a->id }}">Priority for {{ $a->patient->full_name }}</label>
                        <select class="form-select form-select-sm" id="pr-{{ $a->id }}" name="priority">@foreach ($priorities as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                        <button class="btn btn-sm btn-success" type="submit">Check in</button>
                    </div>
                </form>
            </li>
        @empty
            <li class="list-group-item text-body-secondary">No more confirmed appointments today.</li>
        @endforelse
        </ul></div>
    </div>
</div>
