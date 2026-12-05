@extends('layouts.app')
@section('title', 'Billing audit history')
@section('content')
<x-breadcrumbs :items="[['Billing', route('admin.billing.overview')], ['Audit history', null]]" />
<h1 class="h3">Financial audit history</h1><p class="small text-body-secondary">Append-only. Entries cannot be edited or deleted.</p>
<form method="GET" class="row g-2 mb-3"><div class="col-md-4"><label class="form-label small mb-1" for="eq">Invoice number</label><input id="eq" class="form-control" name="q" value="{{ request('q') }}" maxlength="50"></div>
    <div class="col-md-4"><label class="form-label small mb-1" for="et">Event</label><select id="et" class="form-select" name="type"><option value="">All</option>@foreach ($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ ucwords(strtolower(str_replace('_', ' ', $t))) }}</option>@endforeach</select></div><div class="col-md-4 d-flex align-items-end gap-2"><button class="btn btn-primary">Filter</button><a class="btn btn-outline-secondary" href="{{ route('admin.billing.events') }}">Reset</a></div></form>
@if ($events->isEmpty())<p class="text-body-secondary">No events.</p>@else
<div class="table-responsive"><table class="table table-sm align-middle"><caption class="visually-hidden">Events</caption><thead><tr><th scope="col">When</th><th scope="col">Invoice</th><th scope="col">Event</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th><th scope="col">By</th><th scope="col">Detail</th></tr></thead>
    <tbody>@foreach ($events as $e)<tr><td class="text-nowrap">{{ $e->created_at?->format('d M Y H:i') }}</td><td><a href="{{ route('invoices.show', $e->invoice_id) }}">{{ $e->invoice?->invoice_number }}</a></td><td>{{ ucwords(strtolower(str_replace('_', ' ', $e->event_type))) }}</td><td>{{ $e->from_status ? $e->from_status.' → ' : '' }}{{ $e->to_status }}</td><td class="text-end">@if ($e->amount !== null)@money($e->amount)@endif</td><td>{{ $e->actor_role ?? 'system' }}</td><td class="small">{{ $e->detail }}</td></tr>@endforeach</tbody></table></div>{{ $events->links() }}@endif
@endsection
