{{-- Compact utility header for signed-in users. Primary navigation lives in the sidebar, never here. --}}
<header class="cc-header">
    <button type="button" class="cc-icon-btn" data-sidebar-toggle aria-controls="ccSidebar" aria-expanded="false" aria-label="{{ __('nav.toggle') }}"><i class="bi bi-list" aria-hidden="true"></i></button>
    <nav class="cc-crumbs" aria-label="breadcrumb">
        <ol>
            <li class="cc-crumb-root">{{ __('common.role_'.$role) }}</li>
            <li aria-current="page">@yield('title', 'ClinicConnect')</li>
        </ol>
    </nav>
    <div class="cc-header-tools">
        @include('layouts.partials.controls')
        @include('layouts.partials.user-menu')
    </div>
</header>
