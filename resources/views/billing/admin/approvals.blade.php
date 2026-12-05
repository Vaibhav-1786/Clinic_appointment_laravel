@extends('layouts.app')
@section('title', 'Billing approvals')
@section('content')
<x-breadcrumbs :items="[['Billing', route('admin.billing.overview')], ['Approvals', null]]" />
<h1 class="h3">Approval requests</h1>
<ul class="nav nav-pills mb-3">@foreach (['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'] as $s)<li class="nav-item"><a class="nav-link {{ $status === $s ? 'active' : '' }}" @if ($status === $s) aria-current="page" @endif href="{{ route('admin.billing.approvals', ['status' => $s]) }}">{{ ucfirst(strtolower($s)) }}</a></li>@endforeach</ul>
@if ($approvals->isEmpty())<div class="text-center text-body-secondary py-5"><i class="bi bi-check2-all fs-1" aria-hidden="true"></i><p class="mt-2">Nothing here.</p></div>@else
<div class="vstack gap-3">@foreach ($approvals as $a)<div class="card"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-2"><div><strong>{{ ucfirst(strtolower($a->type)) }}</strong> @if ($a->amount) &middot; @money($a->amount)@endif &middot; invoice <a href="{{ route('invoices.show', $a->invoice_id) }}">{{ $a->invoice->invoice_number }}</a> (total @money($a->invoice->total_amount))
        <div class="small text-body-secondary">Requested {{ $a->requested_at?->format('d M Y H:i') }} by {{ $a->requester?->email }}</div></div><x-invoice-status :status="$a->status" /></div>
    <p class="mb-2 mt-2">Reason: {{ $a->request_reason }}</p>
    @if ($a->status === 'PENDING')
    <form method="POST" action="{{ route('admin.billing.decide', $a) }}" class="row g-2" data-confirm="Record this decision?">@csrf
        <div class="col-md-7"><label class="form-label small" for="dr{{ $a->id }}">Decision note (required to reject)</label><input id="dr{{ $a->id }}" class="form-control form-control-sm" name="reason" maxlength="255"></div>
        <div class="col-md-5 d-flex align-items-end gap-2"><button class="btn btn-success btn-sm" name="decision" value="approve" type="submit">Approve</button><button class="btn btn-outline-danger btn-sm" name="decision" value="reject" type="submit">Reject</button></div></form>
    @else<p class="small text-body-secondary mb-0">Decided {{ $a->decided_at?->format('d M Y H:i') }} by {{ $a->decider?->email }}: {{ $a->decision_reason }}</p>@endif
</div></div>@endforeach</div>{{ $approvals->links() }}@endif
@endsection
