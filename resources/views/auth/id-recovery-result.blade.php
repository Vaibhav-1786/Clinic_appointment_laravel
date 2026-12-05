@extends('layouts.app')
@section('title', __('recovery.result_title'))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-3">{{ __('recovery.result_title') }}</h1>
    @if ($result)
        <p>{{ __('recovery.result_'.$result['purpose']) }}</p>
        <ul class="list-unstyled fs-4 fw-semibold font-monospace">
            @foreach ($result['values'] as $v)<li>{{ $v }}</li>@endforeach
        </ul>
        <p class="small text-body-secondary">{{ __('recovery.shown_once') }}</p>
    @else
        <div class="alert alert-warning" role="alert">{{ __('recovery.invalid') }}</div>
    @endif
    <a href="{{ route('login.show', ($kind ?? 'doctor') === 'receptionist' ? 'receptionist' : 'doctor') }}">{{ __('common.back_to_login') }}</a>
</div></div>
@endsection
