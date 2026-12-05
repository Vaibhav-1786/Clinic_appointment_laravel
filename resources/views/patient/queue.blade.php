@extends('layouts.app')
@section('title', 'My token')
@section('content')
<h1 class="h3 mb-3">My queue status today</h1>
<p class="small text-body-secondary" role="status" aria-live="polite">This page shows only your own token. Waiting estimates are approximate: the order can change for urgent patients.</p>
@forelse ($items as $i)
    <div class="card mb-3"><div class="card-body">
        <p class="display-6 mb-1">Token {{ $i['token'] }}</p>
        <p class="mb-1">Dr. {{ $i['doctor'] }} &middot; <x-status-badge :status="$i['status']" /></p>
        @if ($i['status'] === 'Waiting')<p class="mb-1">Patients ahead of you: <strong>{{ $i['ahead'] }}</strong>@if ($i['now_serving']) &middot; Now serving {{ $i['now_serving'] }}@endif</p>
        @elseif ($i['status'] === 'Called')<p class="mb-1 fw-semibold">Please go to the consultation room now.</p>@endif
    </div></div>
@empty
    <div class="alert alert-secondary">You have no token today. Ask at reception after you arrive.</div>
@endforelse
@endsection
