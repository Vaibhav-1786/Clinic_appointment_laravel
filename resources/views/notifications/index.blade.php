@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">Notifications <span class="badge text-bg-primary">{{ $unread }} unread</span></h1>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary btn-sm" href="{{ route('notifications.preferences') }}">Preferences</a>
    <form method="POST" action="{{ route('notifications.read-all') }}" data-loading>@csrf<button class="btn btn-outline-primary btn-sm" type="submit">Mark all as read</button></form></div></div>
<form class="row g-2 mb-3" method="GET" action="{{ route('notifications.index') }}" role="search" aria-label="Filter notifications">
    <div class="col-md-2"><label class="form-label small mb-0" for="ns">Show</label><select class="form-select form-select-sm" id="ns" name="state">@foreach (['' => 'Active', 'unread' => 'Unread', 'read' => 'Read', 'archived' => 'Archived'] as $k => $l)<option value="{{ $k }}" @selected(($f['state'] ?? '') === (string) $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-0" for="nc">Category</label><select class="form-select form-select-sm" id="nc" name="category"><option value="">All</option>@foreach ($categories as $k => $l)<option value="{{ $k }}" @selected(($f['category'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="col-md-2"><label class="form-label small mb-0" for="np">Priority</label><select class="form-select form-select-sm" id="np" name="priority"><option value="">All</option>@foreach (['normal','high','urgent'] as $p)<option @selected(($f['priority'] ?? '') === $p)>{{ $p }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label small mb-0" for="nq">Search</label><input class="form-control form-control-sm" id="nq" name="q" maxlength="100" value="{{ $f['q'] ?? '' }}"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100" type="submit">Apply</button></div>
</form>
<ul class="list-group mb-3">
@forelse ($page as $n)
    <li class="list-group-item d-flex justify-content-between align-items-start gap-2 {{ $n->is_read ? '' : 'list-group-item-primary' }}">
        <div><a class="{{ $n->is_read ? '' : 'fw-bold' }}" href="{{ route('notifications.show', $n->id) }}">{{ $n->title }}</a>@if (! $n->is_read)<span class="visually-hidden"> (unread)</span>@endif
            @if (($n->priority ?? 'normal') !== 'normal')<span class="badge text-bg-{{ $n->priority === 'urgent' ? 'danger' : 'warning' }}">{{ ucfirst($n->priority) }}</span>@endif
            <span class="badge text-bg-light border">{{ $categories[$n->category] ?? ucfirst($n->category) }}</span>
            <div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($n->message, 140) }} &middot; {{ $n->created_at?->diffForHumans() }}</div></div>
        <div class="text-nowrap">
            @if (! empty($links[$n->id]))<a class="btn btn-sm btn-outline-primary" href="{{ $links[$n->id] }}">Open</a>@endif
            <form class="d-inline" method="POST" action="{{ route($n->is_read ? 'notifications.unread' : 'notifications.read', $n->id) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $n->is_read ? 'Mark unread' : 'Mark read' }}</button></form>
            @if (! $n->archived)<form class="d-inline" method="POST" action="{{ route('notifications.archive', $n->id) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Archive</button></form>@endif
        </div>
    </li>
@empty
    <li class="list-group-item text-body-secondary">Nothing here.</li>
@endforelse
</ul>{{ $page->links() }}
@endsection
