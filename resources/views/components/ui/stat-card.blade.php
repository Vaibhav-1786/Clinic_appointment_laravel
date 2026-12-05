@props(['label', 'value', 'icon' => null, 'note' => null, 'href' => null, 'tone' => null])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif @if ($tone) data-tone="{{ $tone }}" @endif {{ $attributes->class(['cc-kpi', 'is-link' => (bool) $href]) }}>
    @if ($icon)<span class="cc-kpi-ico" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>@endif
    <span class="cc-kpi-label">{{ $label }}</span>
    <span class="cc-kpi-value">{{ $value }}</span>
    @if ($note)<span class="cc-kpi-note">{{ $note }}</span>@endif
</{{ $tag }}>
