@extends('layouts.app')
@section('title', __('account.title'))
@section('content')
<h1 class="h3 mb-4">{{ __('account.title') }}</h1>
<div class="row g-4">
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <h2 class="h5">{{ __('account.change_password') }}</h2>
        <form method="POST" action="{{ route('account.password') }}" data-loading novalidate>
            @csrf
            <x-form.input name="current_password" :label="__('account.current_password')" type="password" autocomplete="current-password" required bag="password" />
            <x-form.input name="new_password" :label="__('auth.new_password')" type="password" autocomplete="new-password" required bag="password" :help="__('auth.password_rule')" />
            <x-form.input name="new_password_confirmation" :label="__('auth.confirm_new_password')" type="password" autocomplete="new-password" required bag="password" />
            <button class="btn btn-primary" type="submit">{{ __('account.change_password') }}</button>
        </form>
    </div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <h2 class="h5">{{ __('account.two_factor') }}</h2>
        <p class="text-body-secondary">{{ __('account.two_factor_text') }}
            <span class="badge text-bg-{{ $twoFactorEnabled ? 'success' : 'secondary' }}">{{ $twoFactorEnabled ? __('common.on') : __('common.off') }}</span></p>
        <form method="POST" action="{{ route('account.two-factor') }}" data-loading novalidate>
            @csrf
            <input type="hidden" name="enabled" value="{{ $twoFactorEnabled ? 0 : 1 }}">
            <x-form.input name="current_password" :label="__('account.confirm_with_password')" type="password" autocomplete="current-password" required bag="twofactor" id="tf_current_password" />
            <button class="btn {{ $twoFactorEnabled ? 'btn-outline-danger' : 'btn-primary' }}" type="submit">{{ $twoFactorEnabled ? __('account.turn_off') : __('account.turn_on') }}</button>
        </form>
    </div></div></div>
</div>
@endsection
