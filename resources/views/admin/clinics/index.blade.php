@extends('layouts.app')
@section('title', 'Clinics')
@section('content')
<h1 class="h3">Clinics</h1>
<form class="row g-2 mb-3" method="GET" action="{{ route('admin.clinics.index') }}">
    <div class="col-auto"><input class="form-control form-control-sm" type="text" name="search" placeholder="Search by name" value="{{ $f['search'] ?? '' }}"></div>
    <div class="col-auto">
        <select class="form-select form-select-sm" name="status">
            <option value="">Any status</option>
            <option value="active" @selected(($f['status'] ?? '') === 'active')>Active</option>
            <option value="inactive" @selected(($f['status'] ?? '') === 'inactive')>Inactive</option>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Clinics</caption>
<thead><tr><th scope="col">Name</th><th scope="col">City</th><th scope="col">Status</th><th scope="col">Approval</th></tr></thead>
<tbody>
@forelse ($clinics as $c)
<tr><th scope="row"><a href="{{ route('admin.clinics.show', $c) }}">{{ $c->name }}</a></th><td>{{ $c->city?->name }}</td><td><x-status-badge :status="$c->status" /></td><td><x-status-badge :status="$c->approval_status" /></td></tr>
@empty
<tr><td colspan="4" class="text-body-secondary">No clinics found.</td></tr>
@endforelse
</tbody></table></div>
{{ $clinics->links() }}
@endsection
