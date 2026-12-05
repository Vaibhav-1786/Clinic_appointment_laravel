@extends('layouts.app')
@section('title', $medicine->name)
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ $medicine->name }} @if ($medicine->is_active)<span class="badge text-bg-success fs-6">Active</span>@else<span class="badge text-bg-secondary fs-6">Deactivated</span>@endif</h1>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('admin.medicines.edit', $medicine) }}">Edit</a>
        <form method="POST" action="{{ route($medicine->is_active ? 'admin.medicines.deactivate' : 'admin.medicines.reactivate', $medicine) }}" data-confirm="{{ $medicine->is_active ? 'Deactivate this medicine? It can no longer be newly prescribed.' : 'Reactivate this medicine?' }}">@csrf
            <button class="btn {{ $medicine->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}" type="submit">{{ $medicine->is_active ? 'Deactivate' : 'Reactivate' }}</button></form></div>
</div>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<dl class="row">
    @foreach (['generic_name' => 'Generic name', 'strength' => 'Strength', 'dosage_form' => 'Dosage form', 'category' => 'Category', 'allergen_tags' => 'Allergen tags', 'price' => 'Price', 'stock' => 'Stock', 'supplier' => 'Supplier', 'batch_number' => 'Batch number'] as $k => $l)
        <dt class="col-sm-3">{{ $l }}</dt><dd class="col-sm-9">{{ $medicine->{$k} ?? '—' }}</dd>
    @endforeach
    <dt class="col-sm-3">Expiry date</dt><dd class="col-sm-9">{{ $medicine->expiry_date?->format('d M Y') ?? '—' }}</dd>
    <dt class="col-sm-3">Used on prescription items</dt><dd class="col-sm-9">{{ $usedCount }} <span class="small text-body-secondary">(history is never changed by catalogue edits)</span></dd>
</dl>
<a href="{{ route('admin.medicines.index') }}">&larr; Back to catalogue</a>
@endsection
