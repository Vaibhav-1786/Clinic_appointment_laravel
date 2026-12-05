@props(['href', 'label', 'icon' => null, 'hint' => null])
{{-- Shortcut tile for a destination that has no number to show (never use a KPI card with the word "Open"). --}}
<a href="{{ $href }}" {{ $attributes->class(['cc-action']) }}>
    @if ($icon)<span class="cc-action-ico" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>@endif
    <span class="cc-action-text"><span class="cc-action-label">{{ $label }}</span>@if ($hint)<span class="cc-action-hint">{{ $hint }}</span>@endif</span>
    <i class="bi bi-chevron-right cc-action-chev" aria-hidden="true"></i>
</a>
