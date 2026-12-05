@props(['title' => null, 'id' => null, 'href' => null, 'linkLabel' => null, 'count' => null, 'countTone' => null])
@php($headingId = $title !== null ? ($id ?: 'cc-h-'.substr(md5((string) $title), 0, 8)) : null)
{{-- Dashboard card with an optional heading, header link and count badge. Extra attributes (class, data-*) merge onto <section>. --}}
<section {{ $attributes->class(['cc-card']) }} @if ($headingId) aria-labelledby="{{ $headingId }}" @endif>
    @if ($title !== null)
        <div class="cc-card-head">
            <h2 id="{{ $headingId }}">{{ $title }}@if ($count !== null)<span class="cc-card-count{{ $countTone === 'warn' ? ' cc-card-count--warn' : '' }}">{{ $count }}</span>@endif</h2>
            @if ($href && $linkLabel)<a class="cc-card-link" href="{{ $href }}">{{ $linkLabel }}</a>@endif
        </div>
    @endif
    {{ $slot }}
</section>
