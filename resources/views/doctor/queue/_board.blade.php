<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        @if ($current)
            <p class="mb-0 small text-body-secondary">{{ $current->status === 'In Consultation' ? 'In consultation' : 'Called' }}</p>
            <p class="h4 mb-0">Token {{ $current->tokenLabel() }} <small class="fs-6">{{ $current->displayName() }}</small></p>
        @else
            <p class="mb-0">No patient called or in consultation.</p>
        @endif
    </div>
    <form method="POST" action="{{ route('doctor.queue.call-next') }}" data-loading>@csrf<button class="btn btn-primary" type="submit" @disabled($waitingCount === 0 || $current)>Call next ({{ $waitingCount }} waiting)</button></form>
</div></div>
@php($dt = \App\Services\Queue\OpdQueueService::ROLE_TRANSITIONS['doctor'])
<div class="table-responsive"><table class="table table-sm align-middle">
    <caption class="visually-hidden">Your OPD queue for today</caption>
    <thead><tr><th scope="col">Token</th><th scope="col">Patient</th><th scope="col">Status</th><th scope="col">Priority</th><th scope="col">Notes</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr>
            <th scope="row">{{ $e->tokenLabel() }}</th>
            <td>{{ $e->displayName() }} @if ($e->appointment_id === null)<span class="badge text-bg-warning">Unbooked</span>@endif</td>
            <td><x-status-badge :status="$e->status" /></td>
            <td>{{ $e->priorityLabel() }}</td>
            <td class="small">@if ($e->late_minutes)Late {{ $e->late_minutes }} min. @endif{{ $e->visit_reason }}</td>
            <td class="text-nowrap">
                @foreach ($dt[$e->status] ?? [] as $to)
                    @continue($to === 'Called')
                    @continue($to === 'In Consultation' && $e->appointment_id === null)
                    <form class="d-inline" method="POST" action="{{ route('doctor.queue.status', $e) }}" data-loading>@csrf<input type="hidden" name="status" value="{{ $to }}"><button class="btn btn-sm btn-outline-primary" type="submit">{{ $to === 'In Consultation' ? 'Start consultation' : $to }}</button></form>
                @endforeach
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-body-secondary">Nobody in your queue yet today.</td></tr>
    @endforelse
    </tbody></table></div>
