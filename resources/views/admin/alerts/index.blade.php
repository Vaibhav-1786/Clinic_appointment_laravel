@extends('layouts.app')
@section('title', 'Alert center')
@section('content')
<h1 class="h3">Alert center <span class="badge text-bg-secondary">{{ $unreadCount }} unread</span></h1>
@if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif

<form class="row g-2 mb-3" method="GET" action="{{ route('admin.alerts.index') }}">
    <div class="col-auto">
        <select class="form-select form-select-sm" name="severity">
            <option value="">Any severity</option>
            @foreach (['URGENT','ATTENTION','INFORMATION'] as $s)
            <option value="{{ $s }}" @selected(($f['severity'] ?? '') === $s)>{{ $s }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-auto">
        <select class="form-select form-select-sm" name="resolved">
            <option value="">Any</option>
            <option value="0" @selected(($f['resolved'] ?? '') === '0')>Unresolved</option>
            <option value="1" @selected(($f['resolved'] ?? '') === '1')>Resolved</option>
        </select>
    </div>
    <div class="col-auto"><input class="form-control form-control-sm" type="text" name="search" placeholder="Search title" value="{{ $f['search'] ?? '' }}"></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary" type="submit">Filter</button></div>
</form>

<form method="POST" action="{{ route('admin.alerts.generate') }}" class="mb-3">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Check for new alerts now</button></form>

<div class="table-responsive"><table class="table align-middle"><caption class="visually-hidden">Alerts</caption>
<thead><tr><th scope="col">Severity</th><th scope="col">Title</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
<tbody>
@forelse ($alerts as $a)
<tr class="{{ $a->is_resolved ? 'text-body-secondary' : '' }}">
<td><x-status-badge :status="$a->severity" /></td>
<td>@if($a->action_url)<a href="{{ $a->action_url }}">{{ $a->title }}</a>@else{{ $a->title }}@endif</td>
<td class="small">{{ $a->alert_type }}</td>
<td>{{ $a->is_resolved ? 'Resolved' : ($a->is_read ? 'Read' : 'Unread') }}</td>
<td class="d-flex gap-2">
    @unless ($a->is_resolved)
        @unless ($a->is_read)
        <form method="POST" action="{{ route('admin.alerts.read', $a) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Mark read</button></form>
        @endunless
        <form method="POST" action="{{ route('admin.alerts.resolve', $a) }}">@csrf<button class="btn btn-sm btn-outline-success" type="submit">Resolve</button></form>
    @endunless
</td>
</tr>
@empty
<tr><td colspan="5" class="text-body-secondary">No alerts match this filter.</td></tr>
@endforelse
</tbody></table></div>
{{ $alerts->links() }}
@endsection
