@extends('layouts.app')
@section('title', __('auth.verification_title'))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-2">{{ __('auth.enter_code') }}</h1>
    <p class="text-body-secondary">{{ __('auth.code_sent', ['minutes' => $minutes]) }}</p>
    <form method="POST" action="{{ route('2fa.verify') }}" data-loading novalidate>
        @csrf
        <x-form.input name="otp" :label="__('auth.verification_title')" autocomplete="one-time-code" inputmode="numeric" maxlength="6" required />
        <button class="btn btn-primary w-100" type="submit">{{ __('auth.verify_login') }}</button>
    </form>
    <form method="POST" action="{{ route('2fa.resend') }}" class="mt-3 text-center">@csrf
        <button class="btn btn-link" type="submit">{{ __('auth.send_new_code') }}</button>
    </form>
</div></div>
@endsection
