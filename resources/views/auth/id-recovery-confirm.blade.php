@extends('layouts.app')
@section('title', __('recovery.confirm_title'))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-3">{{ __('recovery.confirm_title') }}</h1>
    @if ($usable)
        <p>{{ __('recovery.confirm_body') }}</p>
        <form method="POST" action="{{ route('recovery.reveal', $token) }}" data-loading>
            @csrf
            <button class="btn btn-primary w-100" type="submit">{{ __('recovery.show_once') }}</button>
        </form>
    @else
        <div class="alert alert-warning" role="alert">{{ __('recovery.invalid') }}</div>
        <a href="{{ route('login.show', ($kind ?? 'doctor') === 'receptionist' ? 'receptionist' : 'doctor') }}">{{ __('common.back_to_login') }}</a>
    @endif
</div></div>
@endsection
