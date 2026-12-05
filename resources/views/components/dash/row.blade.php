@props(['title', 'href' => null])
{{-- One <li> of a `<ul class="cc-rows">`. Slots: `lead` (e.g. a time), `meta` (cc-row-meta spans), default = trailing badge/buttons. --}}
<li {{ $attributes->class(['cc-row']) }}>
    @isset($lead){{ $lead }}@endisset
    <div class="cc-row-main">
        @if ($href)<a class="cc-row-title" href="{{ $href }}">{{ $title }}</a>@else<span class="cc-row-title">{{ $title }}</span>@endif
        @isset($meta){{ $meta }}@endisset
    </div>
    {{ $slot }}
</li>
