@php
    $user = auth()->user();
    $role = $user?->role;
    $area = trim($__env->yieldContent('area')) ?: ($role ?? 'guest');
    $displayName = null;
    $theme = null;
    if ($user) {
        $displayName = match ($role) {
            'patient' => $user->patient?->full_name,
            'doctor' => $user->doctor?->full_name,
            'receptionist' => $user->receptionist?->full_name,
            default => null,
        } ?: \Illuminate\Support\Str::before((string) $user->email, '@');
        // Each account owns its theme (users.theme_preference); it is rendered server-side so there is no flash.
        $theme = in_array($user->theme_preference, \App\Http\Controllers\ThemeController::CHOICES, true) ? $user->theme_preference : 'auto';
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ $theme === 'dark' ? 'dark' : 'light' }}"@if ($user) data-theme-pref="{{ $theme }}" data-theme-url="{{ route('account.theme') }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ClinicConnect') · ClinicConnect</title>
    {{-- Apply the theme (and the remembered sidebar state) before first paint. Must stay in sync with resources/js/theme.js and sidebar.js.
         Signed-in users: the account's own preference from <html data-theme-pref>. Guests: localStorage. --}}
    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            try {
                var d = document.documentElement;
                var p = d.getAttribute('data-theme-pref');
                if (!p) { try { p = localStorage.getItem('cc-theme'); } catch (e) {} }
                p = p || 'auto';
                var dark = p === 'dark' || (p === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                d.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
                @if ($user)
                try { if (localStorage.getItem('cc-sidebar-{{ $user->id }}') === '1') d.classList.add('cc-sidebar-collapsed'); } catch (e) {}
                @endif
            } catch (e) {}
        })();
    </script>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1d5fd1">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    @vite([$user ? 'resources/css/shell.css' : 'resources/css/guest.css', 'resources/js/app.js'])
    @stack('head')
</head>
@if ($user)
<body class="cc-shell cc-area-{{ $area }}">
<a class="skip-link" href="#main-content">{{ __('nav.skip') }}</a>
@include('layouts.partials.sidebar')
<div class="cc-scrim" data-sidebar-scrim hidden></div>
<div class="cc-main">
    @include('layouts.partials.header')
    <main id="main-content" class="cc-content" tabindex="-1">
        @hasSection('page_heading')<div class="cc-page-heading">@yield('page_heading')</div>@endif
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
    @include('layouts.partials.footer')
</div>
@else
<body class="cc-area-{{ $area }} cc-ref d-flex flex-column min-vh-100">
<a class="skip-link" href="#main-content">{{ __('nav.skip') }}</a>
@include('layouts.partials.topnav')
<main id="main-content" class="@yield('main_class', 'container-xxl py-4') flex-grow-1" tabindex="-1">
    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
    @endif
    @yield('content')
</main>
@include('layouts.partials.footer')
@endif
<span id="cc-pwa" hidden data-offline="{{ __('pwa.offline') }}" data-update="{{ __('pwa.update') }}" data-reload="{{ __('pwa.reload') }}"></span>
@stack('scripts')
</body>
</html>
