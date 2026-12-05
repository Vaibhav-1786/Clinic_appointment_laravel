@props(['items'])
{{-- Navigation rows. items: [[route name, translation key, bootstrap-icon class], ...]. Labels are translated here. --}}
<div {{ $attributes->class(['cc-link-list']) }}>
    @foreach ($items as $item)
        @php([$route, $labelKey, $icon] = array_values($item))
        <x-ui.tile :route="$route" :label="__($labelKey)" :icon="$icon" />
    @endforeach
</div>
