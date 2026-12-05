@extends('layouts.app')
@section('title', $n->title)
@section('content')
<nav aria-label="Breadcrumb"><a href="{{ route('notifications.index') }}">&larr; Notifications</a></nav>
<div class="card mt-3"><div class="card-body">
    <p class="small text-body-secondary mb-1">{{ $categories[$n->category] ?? ucfirst($n->category) }} &middot; {{ $n->created_at?->format('d M Y H:i') }}</p>
    <h1 class="h4">{{ $n->title }}</h1>
    <p style="white-space:pre-line">{{ $n->message }}</p>
    @if ($link)<a class="btn btn-primary" href="{{ $link }}">Open related item</a>@endif
</div></div>
@endsection
