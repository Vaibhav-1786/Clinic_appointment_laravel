{{-- Language, theme and (signed-in) notification bell. Shared by the public top bar and the signed-in header. --}}
<div class="cc-controls">
    <form method="POST" action="{{ route('locale.update') }}" class="cc-locale" data-locale-form>
        @csrf
        <label for="cc-locale" class="visually-hidden">{{ __('nav.language') }}</label>
        <select id="cc-locale" name="locale" class="form-select form-select-sm">
            @foreach (config('clinicconnect.locales') as $code => $name)
                <option value="{{ $code }}" lang="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $name }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-outline-secondary btn-sm"><span class="visually-hidden">{{ __('nav.language_apply') }}</span><i class="bi bi-translate" aria-hidden="true"></i></button>
    </form>
    <div class="dropdown">
        <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('nav.choose_theme') }}">
            <i class="bi bi-circle-half" data-theme-icon aria-hidden="true"></i><span class="visually-hidden">{{ __('nav.theme') }}</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><button type="button" class="dropdown-item" data-theme-choice="light" aria-pressed="false"><i class="bi bi-sun me-2" aria-hidden="true"></i>{{ __('nav.light') }}</button></li>
            <li><button type="button" class="dropdown-item" data-theme-choice="dark" aria-pressed="false"><i class="bi bi-moon-stars me-2" aria-hidden="true"></i>{{ __('nav.dark') }}</button></li>
            <li><button type="button" class="dropdown-item" data-theme-choice="auto" aria-pressed="false"><i class="bi bi-circle-half me-2" aria-hidden="true"></i>{{ __('nav.system') }}</button></li>
        </ul>
    </div>
    @auth
        <div class="dropdown position-relative" data-bell data-url="{{ route('notifications.counts') }}">
            <button class="btn btn-outline-secondary btn-sm position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-bell" aria-hidden="true"></i><span class="visually-hidden" data-bell-label>{{ __('nav.notifications') }}</span>
                <span class="badge rounded-pill text-bg-danger cc-bell-badge" data-bell-count hidden>0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end cc-bell-menu">
                <ul class="list-unstyled m-0" data-bell-list><li class="dropdown-item-text small text-body-secondary"><span class="visually-hidden">{{ __('nav.loading') }}</span><span class="cc-skeleton" aria-hidden="true"></span><span class="cc-skeleton w-75" aria-hidden="true"></span></li></ul>
                <hr class="dropdown-divider">
                <a class="dropdown-item small text-center" href="{{ route('notifications.index') }}">{{ __('nav.all_notifications') }}</a>
            </div>
        </div>
    @endauth
</div>
