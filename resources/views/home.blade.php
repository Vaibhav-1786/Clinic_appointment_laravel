@extends('layouts.app')
@section('title', __('home.title'))
@section('main_class', 'cc-main-home')
@section('footer_logo', '1')
@section('footer_rights', '1')
@section('footer_note')<i class="bi bi-code-slash" aria-hidden="true"></i>{{ __('nav.footer_wip') }}@endsection
@section('content')
<div class="cc-landing">
    <section class="cc-landing-hero" aria-labelledby="home-title">
        <div class="cc-landing-photo" style="--photo: url('{{ asset('images/ref/landing-doctor.jpg') }}')" aria-hidden="true"></div>
        <div class="cc-landing-copy">
            <div class="cc-chip-row">
                <span class="cc-lchip"><i class="bi bi-shield-fill-check" aria-hidden="true"></i>{{ __('home.badge_access') }}</span>
                <span class="cc-lchip"><i class="bi bi-bar-chart-fill" aria-hidden="true"></i>{{ __('home.badge_audit') }}</span>
            </div>
            <h1 id="home-title" class="cc-landing-h1">{!! preg_replace('/(\S+\.?)$/u', '<span class="cc-grad">$1</span>', e(__('home.headline')), 1) !!}</h1>
            <p class="cc-landing-lead">{{ __('home.lead') }}</p>
            <div class="cc-landing-cta">
                @guest
                    <a class="cc-cta cc-cta--solid" href="{{ route('login.show', 'patient') }}"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>{{ __('common.log_in') }}<i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    <a class="cc-cta cc-cta--ghost" href="{{ route('register') }}"><i class="bi bi-person-plus" aria-hidden="true"></i>{{ __('home.register') }}</a>
                @else
                    <a class="cc-cta cc-cta--solid" href="{{ route('dashboard') }}">{{ __('home.go_dashboard') }}<i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                @endguest
            </div>
            <span class="cc-lchip cc-lchip--wide"><i class="bi bi-people-fill" aria-hidden="true"></i>{{ __('home.badge_portals') }}</span>
        </div>
        <div class="cc-float cc-float--lang">
            <i class="bi bi-translate cc-float-ico" aria-hidden="true"></i>
            <div><span>{{ __('home.badge_languages') }}</span><div class="cc-langs">@foreach (config('clinicconnect.locales') as $code => $name)<span class="cc-lang" lang="{{ $code }}" title="{{ $name }}">{{ $code === 'en' ? 'EN' : mb_substr($name, 0, 2) }}</span>@endforeach</div></div>
        </div>
        <button type="button" class="cc-float cc-float--pwa" data-pwa-install="pwa-hint" aria-controls="pwa-hint">
            <i class="bi bi-phone cc-float-ico" aria-hidden="true"></i><span>{{ __('home.badge_pwa') }}</span><i class="bi bi-arrow-right cc-float-go" aria-hidden="true"></i>
        </button>
        <p id="pwa-hint" class="cc-pwa-hint" role="status" hidden>{{ __('home.install_hint') }}</p>
    </section>
</div>
@endsection
