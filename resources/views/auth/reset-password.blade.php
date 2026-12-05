@extends('layouts.app')
@section('title', __('auth.choose_new_password'))
@section('content')
<div class="card cc-auth-card mx-auto"><div class="card-body p-4">
    <h1 class="h4 mb-3">{{ __('auth.choose_new_password') }}</h1>
    <form method="POST" action="{{ route('password.update') }}" data-loading novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" :label="__('common.email')" type="email" autocomplete="username" :value="$email" required />
        <x-form.input name="password" :label="__('auth.new_password')" type="password" autocomplete="new-password" required :help="__('auth.password_rule')" />
        <x-form.input name="password_confirmation" :label="__('auth.confirm_new_password')" type="password" autocomplete="new-password" required />
        <button class="btn btn-primary w-100" type="submit">{{ __('auth.reset_password') }}</button>
    </form>
</div></div>
@endsection
