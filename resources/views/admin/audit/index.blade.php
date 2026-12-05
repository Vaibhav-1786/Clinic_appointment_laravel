@extends('layouts.app')
@section('title', 'Audit log')
@section('content')
<h1 class="h3">Audit log</h1>
<form class="row g-2 mb-3" method="GET" action="{{ route('admin.audit.index') }}">
    <div class="col-auto"><input class="form-control form-control-sm" type="text" name="action" placeholder="Action" value="{{ $f['action'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="text" name="role" placeholder="Role" value="{{ $f['role'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="number" name="clinic_id" placeholder="Clinic ID" value="{{ $f['clinic_id'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="date" name="from" value="{{ $f['from'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="date" name="to" value="{{ $f['to'] ?? '' }}"></div>
    <div class="col-auto"><input class="form-control form-control-sm" type="text" name="search" placeholder="Search description" value="{{ $f['search'] ?? '' }}"></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>
<div class="table-responsive"><table class="table table-sm align-middle"><caption class="visually-hidden">Audit log entries</caption>
<thead><tr><th scope="col">When</th><th scope="col">User</th><th scope="col">Role</th><th scope="col">Action</th><th scope="col">Clinic</th><th scope="col">Description</th></tr></thead>
<tbody>
@forelse ($logs as $log)
<tr>
<td class="small">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
<td class="small">#{{ $log->user_id }}</td>
<td class="small">{{ $log->role }}</td>
<td class="small">{{ $log->action }}</td>
<td class="small">{{ $log->clinic_id ?? '—' }}</td>
<td class="small">{{ $log->description }}</td>
</tr>
@empty
<tr><td colspan="6" class="text-body-secondary">No matching audit entries.</td></tr>
@endforelse
</tbody></table></div>
{{ $logs->links() }}
@endsection
