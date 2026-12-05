@props(['items' => []])
{{-- items: list of [label, url|null]; the last one is the current page --}}
<nav aria-label="breadcrumb"><ol class="breadcrumb">
    @foreach ($items as $i => [$label, $url])
        @if ($loop->last || ! $url)<li class="breadcrumb-item active" @if($loop->last) aria-current="page" @endif>{{ $label }}</li>
        @else<li class="breadcrumb-item"><a href="{{ $url }}">{{ $label }}</a></li>@endif
    @endforeach
</ol></nav>
