@props(['title' => null, 'icon' => null, 'inline' => false])
{{-- Empty state. Default: centred block with icon, title and optional hint (slot). `inline`: one muted line, slot appended. --}}
@if ($inline)
    <p {{ $attributes->class(['cc-empty']) }}>{{ $title }}@if (trim((string) $slot) !== '') {{ $slot }}@endif</p>
@else
    <div {{ $attributes->class(['cc-empty-state']) }}>
        @if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif
        <p class="cc-empty-title">{{ $title }}</p>
        @if (trim((string) $slot) !== '')<p class="cc-empty-hint">{{ $slot }}</p>@endif
    </div>
@endif
