@extends('layouts.app')
@section('title', 'Assistance requests')
@section('content')
<h1 class="h3">Patient assistance requests</h1>
<x-disclaimer text="These are in-app requests only. Contact the patient directly. No clinical records are shown here." />
@if ($alerts->isEmpty())<p class="text-body-secondary">No requests for this clinic.</p>@else
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Assistance requests</caption><thead><tr><th scope="col">Patient</th><th scope="col">Phone</th><th scope="col">Sent</th><th scope="col">Message</th><th scope="col">Status</th><th></th></tr></thead><tbody>
@foreach ($alerts as $a)<tr><td>{{ $a->patient?->full_name }}</td><td>{{ $a->patient?->user?->phone }}</td><td>{{ $a->created_at->format('d M H:i') }}</td><td>{{ $a->note }}</td><td><x-status-badge :status="$a->status" />
@if ($a->acknowledged_at)<div class="small text-body-secondary">acknowledged {{ $a->acknowledged_at->format('d M H:i') }}</div>@endif
@if ($a->resolved_at)<div class="small text-body-secondary">resolved {{ $a->resolved_at->format('d M H:i') }}</div>@endif
@if ($svc->alertFailed($a))<div class="small text-danger">no staff alert was delivered</div>@endif</td><td class="text-end text-nowrap">
@if ($a->status === 'SENT')<form class="d-inline" method="POST" action="{{ desk_route('sos.acknowledge', $a) }}" data-loading>@csrf<button class="btn btn-sm btn-warning" type="submit">Acknowledge</button></form>@endif
@if (in_array($a->status, ['SENT', 'ACKNOWLEDGED']))<form class="d-inline" method="POST" action="{{ desk_route('sos.resolve', $a) }}" data-confirm="Mark as resolved?">@csrf<button class="btn btn-sm btn-success" type="submit">Resolve</button></form>@endif</td></tr>@endforeach
</tbody></table></div>{{ $alerts->links() }}@endif
@endsection
