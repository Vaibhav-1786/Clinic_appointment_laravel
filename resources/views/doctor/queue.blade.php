@extends('layouts.app')
@section('title', 'My queue')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><h1 class="h3 mb-0">My queue today</h1></div>
<p class="small text-body-secondary" role="status" aria-live="polite" data-opd-live>Refreshes automatically every {{ $pollSeconds }} seconds.</p>
<div data-opd-board data-board-url="{{ route('doctor.queue.board') }}" data-poll-seconds="{{ $pollSeconds }}">@include('doctor.queue._board')</div>
@endsection
