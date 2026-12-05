@props(['route', 'label', 'icon', 'square' => false, 'compact' => false, 'chevron' => true])
{{-- A navigation row: small icon, label, chevron. (square/compact kept for older callers; layout is now uniform.) --}}
<a href="{{ route($route) }}" {{ $attributes->class(['cc-link-row']) }}>
    <i class="bi {{ $icon }} cc-link-ico" aria-hidden="true"></i>
    <span class="cc-link-label">{{ $label }}</span>
    @if ($chevron)<i class="bi bi-chevron-right cc-link-chev" aria-hidden="true"></i>@endif
</a>
