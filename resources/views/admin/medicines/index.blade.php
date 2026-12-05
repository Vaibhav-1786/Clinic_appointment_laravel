@extends('layouts.app')
@section('title', 'Medicine catalogue')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Medicine catalogue</h1>
    <a class="btn btn-primary" href="{{ route('admin.medicines.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add medicine</a>
</div>
@if (session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
<form method="GET" class="row g-2 mb-3" role="search" aria-label="Search medicines">
    <div class="col-12 col-md-5"><label class="form-label small mb-1" for="q">Search</label><input id="q" name="q" value="{{ $q }}" class="form-control" maxlength="100" placeholder="Name, generic name or category"></div>
    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="status">Status</label>
        <select id="status" name="status" class="form-select">@foreach (['all' => 'All', 'active' => 'Active', 'inactive' => 'Deactivated'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-6 col-md-2"><label class="form-label small mb-1" for="form">Dosage form</label>
        <select id="form" name="form" class="form-select"><option value="">Any</option>@foreach ($forms as $f)<option value="{{ $f }}" @selected($form === $f)>{{ ucfirst($f) }}</option>@endforeach</select></div>
    <div class="col-12 col-md-2 d-flex align-items-end"><button class="btn btn-outline-primary w-100" type="submit">Filter</button></div>
</form>
<div class="table-responsive" tabindex="0" role="region" aria-label="Medicine list"><table class="table align-middle">
    <caption class="visually-hidden">Medicine catalogue</caption>
    <thead><tr><th scope="col">Name</th><th scope="col">Generic</th><th scope="col">Strength</th><th scope="col">Form</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
    <tbody>
    @forelse ($medicines as $m)
        <tr>
            <td><a href="{{ route('admin.medicines.show', $m) }}">{{ $m->name }}</a></td>
            <td>{{ $m->generic_name ?? '—' }}</td><td>{{ $m->strength ?? '—' }}</td><td>{{ $m->dosage_form ? ucfirst($m->dosage_form) : '—' }}</td>
            <td>@if ($m->is_active)<span class="badge text-bg-success">Active</span>@else<span class="badge text-bg-secondary">Deactivated</span>@endif</td>
            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.medicines.edit', $m) }}">Edit</a></td>
        </tr>
    @empty
        <tr><td colspan="6" class="text-body-secondary">No medicines match.</td></tr>
    @endforelse
    </tbody></table></div>
{{ $medicines->links() }}
@endsection
