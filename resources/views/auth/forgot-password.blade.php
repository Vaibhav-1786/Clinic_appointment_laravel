@extends('layouts.app')
@section('title', __('auth.forgot_title'))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-3">{{ __('auth.reset_title') }}</h1>
    <p class="text-body-secondary">{{ __('auth.reset_intro') }}</p>
    <form method="POST" action="{{ route('password.email') }}" data-loading novalidate>
        @csrf
        <x-form.input name="email" :label="__('common.email')" type="email" autocomplete="email" required />
        <button class="btn btn-primary w-100" type="submit">{{ __('auth.send_reset') }}</button>
    </form>
    <p class="mt-3 mb-0 small"><a href="{{ route('login.show', 'patient') }}">{{ __('common.back_to_login') }}</a></p>
</div></div>
@endsection
