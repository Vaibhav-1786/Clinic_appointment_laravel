<nav class="navbar navbar-expand-xl cc-topbar cc-topbar--{{ $area }}" aria-label="{{ __('nav.main_navigation') }}">
    <div class="cc-topbar-inner">
        <a class="navbar-brand" href="{{ route('home') }}"><img class="cc-logo" src="{{ asset('images/logo-mark.svg') }}" alt="" width="42" height="38"><span class="cc-brand-text">Clinic<span class="cc-brand-b">Connect</span></span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="{{ __('nav.toggle') }}">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-xl-0 align-items-xl-center">
                {{-- Public landing sections (guests only). --}}
                @guest
                    @if ($area === 'guest')
                        <li class="nav-item cc-landing-links"><a class="nav-link active" href="{{ route('home') }}"><i class="bi bi-house-door cc-nav-ico" aria-hidden="true"></i><span>{{ __('home.nav_home') }}</span></a></li>
                        <li class="nav-item cc-landing-links"><a class="nav-link" href="{{ route('home') }}#features"><span>{{ __('home.nav_features') }}</span></a></li>
                        <li class="nav-item cc-landing-links"><a class="nav-link" href="{{ route('home') }}#about"><span>{{ __('home.nav_about') }}</span></a></li>
                        <li class="nav-item cc-landing-links"><a class="nav-link" href="{{ route('home') }}#contact"><span>{{ __('home.nav_contact') }}</span></a></li>
                    @endif
                @endguest
            </ul>
            <div class="cc-nav-tools d-flex flex-wrap align-items-center gap-2">
                @include('layouts.partials.controls')
            </div>
        </div>
    </div>
</nav>
