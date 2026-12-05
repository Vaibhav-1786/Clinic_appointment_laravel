@props(['title' => null, 'glass' => false])
<section {{ $attributes->class(['cc-card']) }}>
    @if ($title)<div class="cc-card-head"><h2>{{ $title }}</h2></div>@endif
    {{ $slot }}
</section>
