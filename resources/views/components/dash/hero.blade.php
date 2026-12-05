@props(['title', 'initial' => null, 'role' => null])
{{-- Dashboard welcome strip: avatar initial, the page's single <h1>, role chip, optional meta line and action buttons.
     Slots: `meta` (inline content after the role chip), `actions` (buttons/links). --}}
<header {{ $attributes->class(['cc-hero']) }}>
    <div class="cc-hero-id">
        <span class="cc-hero-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) ($initial ?? $title), 0, 1)) }}</span>
        <div class="min-w-0">
            <h1>{{ $title }}</h1>
            @if ($role || isset($meta))
                <p class="cc-hero-meta">@if ($role)<span class="cc-chip cc-chip--brand">{{ $role }}</span>@endif @isset($meta)<span>{{ $meta }}</span>@endisset</p>
            @endif
        </div>
    </div>
    @isset($actions)<div class="cc-page-actions">{{ $actions }}</div>@endisset
</header>
