@extends('layouts.app')
@section('title', $medicine->exists ? 'Edit medicine' : 'Add medicine')
@section('content')
<h1 class="h3 mb-3">{{ $medicine->exists ? 'Edit medicine' : 'Add medicine' }}</h1>
@if ($medicine->exists)<div class="alert alert-info small" role="note">Changes here do <strong>not</strong> alter existing prescriptions: each prescription keeps the medicine name it was written with.</div>@endif
@if ($errors->any())<div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div>@endif
<form method="POST" action="{{ $medicine->exists ? route('admin.medicines.update', $medicine) : route('admin.medicines.store') }}" class="row g-3" novalidate>
    @csrf @if ($medicine->exists) @method('PUT') @endif
    @php($f = fn ($k) => old($k, $medicine->{$k}))
    @foreach ([['name', 'Name', true, 'col-md-6'], ['generic_name', 'Generic name', false, 'col-md-6'], ['strength', 'Strength (e.g. 500 mg)', false, 'col-md-4'], ['category', 'Category', false, 'col-md-4'], ['allergen_tags', 'Allergen tags (comma separated)', false, 'col-md-4'], ['supplier', 'Supplier', false, 'col-md-6'], ['batch_number', 'Batch number', false, 'col-md-6']] as [$k, $label, $req, $col])
        <div class="col-12 {{ $col }}"><label class="form-label" for="{{ $k }}">{{ $label }}@if ($req) <span class="text-danger" aria-hidden="true">*</span>@endif</label>
            <input id="{{ $k }}" name="{{ $k }}" value="{{ $f($k) }}" class="form-control @error($k) is-invalid @enderror" @required($req) aria-describedby="{{ $k }}-err">
            @error($k)<div id="{{ $k }}-err" class="invalid-feedback">{{ $message }}</div>@enderror</div>
    @endforeach
    <div class="col-12 col-md-4"><label class="form-label" for="dosage_form">Dosage form</label>
        <select id="dosage_form" name="dosage_form" class="form-select @error('dosage_form') is-invalid @enderror"><option value="">—</option>@foreach ($forms as $o)<option value="{{ $o }}" @selected($f('dosage_form') === $o)>{{ ucfirst($o) }}</option>@endforeach</select>
        @error('dosage_form')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-6 col-md-4"><label class="form-label" for="price">Price</label><input id="price" name="price" inputmode="decimal" value="{{ $f('price') }}" class="form-control @error('price') is-invalid @enderror">@error('price')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-6 col-md-4"><label class="form-label" for="stock">Stock</label><input id="stock" name="stock" inputmode="numeric" value="{{ $f('stock') }}" class="form-control @error('stock') is-invalid @enderror">@error('stock')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12 col-md-4"><label class="form-label" for="expiry_date">Expiry date</label><input id="expiry_date" type="date" name="expiry_date" value="{{ $medicine->exists && ! old('expiry_date') ? $medicine->expiry_date?->format('Y-m-d') : old('expiry_date') }}" class="form-control @error('expiry_date') is-invalid @enderror">@error('expiry_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit">Save</button><a class="btn btn-outline-secondary" href="{{ route('admin.medicines.index') }}">Cancel</a></div>
</form>
@endsection
