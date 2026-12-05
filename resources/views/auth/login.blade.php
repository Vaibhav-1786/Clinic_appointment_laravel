@extends('layouts.app')
@section('title', __('auth.portal_'.$role))
@section('area', 'login')
@section('main_class', 'cc-main-login')
@section('footer_note', __('nav.footer_better'))
@section('content')
@php($roleIcons = ['patient' => 'bi-person-fill', 'doctor' => 'bi-heart-pulse-fill', 'receptionist' => 'bi-clipboard2-pulse-fill', 'admin' => 'bi-shield-lock-fill'])
<div class="cc-auth-wrap" style="--login-bg: url('{{ asset('images/ref/login-bg.jpg') }}')">
<div class="card cc-auth-card mx-auto">
<div class="cc-login-card">
    <div class="cc-login-head">
        <span class="cc-login-avatar"><i class="bi {{ $roleIcons[$role] ?? 'bi-person-fill' }}" aria-hidden="true"></i></span>
        <div>
            <h1>{{ __('auth.portal_'.$role) }}</h1>
            <p>{{ __('auth.login_subtitle') }}</p>
        </div>
    </div>
    <form method="POST" action="{{ route('login.'.$role) }}" data-loading novalidate>
        @csrf
        @if ($portal['fields'] === 'email')
            <x-form.input name="email" :label="__('common.email')" type="email" autocomplete="username" required class="cc-field" icon="bi-envelope" />
        @else
            <x-form.input name="staff_id" :label="__('auth.id_'.$role)" autocomplete="username" required class="cc-field" icon="bi-person-badge" />
            <x-form.input name="clinic_id" :label="__('auth.clinic_id')" required class="cc-field" icon="bi-hospital" />
        @endif
        <x-form.input name="password" :label="__('common.password')" type="password" autocomplete="current-password" required class="cc-field" icon="bi-lock" />
        @if ($role === 'patient' && $cities->isNotEmpty())
            <div class="cc-field cc-field--select mb-3">
                <i class="bi bi-geo-alt cc-field-ico" aria-hidden="true"></i>
                <label for="city_id" class="cc-select-label">{{ __('auth.city_optional') }}</label>
                <select id="city_id" name="city_id" class="form-select">
                    <option value="">{{ __('auth.keep_city') }}</option>
                    @foreach ($cities as $city)<option value="{{ $city->id }}" @selected(old('city_id') == $city->id)>{{ $city->name }}</option>@endforeach
                </select>
            </div>
        @endif
        <button class="btn btn-primary w-100" type="submit"><span>{{ __('common.log_in') }}</span><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i></button>
    </form>
    @if ($googleClientId)
        <hr>
        <div id="google-signin" data-client-id="{{ $googleClientId }}" data-endpoint="{{ route('login.google') }}" aria-label="Sign in with Google"></div>
        <div id="google-error" class="text-danger small mt-2" role="alert"></div>
        @push('scripts')
            <script nonce="{{ $cspNonce ?? '' }}" src="https://accounts.google.com/gsi/client" async defer></script>
        @endpush
    @endif
    <div class="cc-login-links">
        <a href="{{ route('password.request') }}">{{ __('auth.forgot_password') }}</a>
        @if ($role === 'patient')<span class="cc-login-sep" aria-hidden="true"></span><a href="{{ route('register') }}">{{ __('auth.create_account') }}</a>@endif
    </div>
    @if ($role === 'doctor')<p class="cc-login-extra"><a href="{{ route('recovery.request', 'doctor') }}">{{ __('recovery.link_doctor') }}</a> &middot; <a href="{{ route('recovery.request', 'clinic') }}">{{ __('recovery.link_clinic') }}</a></p>@endif
    @if ($role === 'receptionist')<p class="cc-login-extra"><a href="{{ route('recovery.request', 'receptionist') }}">{{ __('recovery.link_receptionist') }}</a> &middot; <a href="{{ route('recovery.request', 'clinic') }}">{{ __('recovery.link_clinic') }}</a></p>@endif
</div>
</div>
</div>
@endsection
