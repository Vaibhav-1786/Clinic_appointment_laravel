{{-- Signed-in identity: avatar + name opens the account menu (profile, security, notifications, log out). --}}
<div class="dropdown cc-user">
    <button type="button" class="cc-user-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('nav.account_menu') }}">
        <span class="cc-avatar-sm" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) $displayName, 0, 1)) }}</span>
        <span class="cc-user-name">{{ $displayName }}</span>
        <i class="bi bi-chevron-down cc-user-caret" aria-hidden="true"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header">{{ $displayName }} · {{ __('common.role_'.$role) }}</h6></li>
        @if ($role === 'patient')
            <li><a class="dropdown-item {{ request()->routeIs('patient.profile.*') ? 'active' : '' }}" href="{{ route('patient.profile.show') }}">{{ __('nav.my_profile') }}</a></li>
        @endif
        <li><a class="dropdown-item {{ request()->routeIs('account.*') ? 'active' : '' }}" href="{{ route('account.security') }}">{{ __('nav.account_security') }}</a></li>
        <li><a class="dropdown-item" href="{{ route('notifications.index') }}">{{ __('nav.all_notifications') }}</a></li>
        <li><a class="dropdown-item" href="{{ route('notifications.preferences') }}">{{ __('nav.notification_preferences') }}</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>{{ __('nav.log_out') }}</button></form></li>
    </ul>
</div>
