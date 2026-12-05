@extends('layouts.app')
@section('title', __('recovery.title_'.$kind))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-3">{{ __('recovery.title_'.$kind) }}</h1>
    <p class="text-body-secondary">{{ __('recovery.intro_'.$kind) }}</p>
    <form method="POST" action="{{ route('recovery.send', $kind) }}" data-loading novalidate>
        @csrf
        <x-form.input name="email" :label="__('common.email')" type="email" autocomplete="email" required />
        <button class="btn btn-primary w-100" type="submit">{{ __('recovery.send_link') }}</button>
    </form>
    <p class="mt-3 mb-1 small text-body-secondary">{{ __('recovery.not_password') }}</p>
    <p class="mb-0 small"><a href="{{ route('login.show', ($kind ?? 'doctor') === 'receptionist' ? 'receptionist' : 'doctor') }}">{{ __('common.back_to_login') }}</a></p>
</div></div>
@endsection
