@props(['route', 'label', 'match' => null])
@php
    $patterns = $match ?? [$route];
    $isActive = request()->routeIs(...$patterns);
@endphp
<li><a href="{{ route($route) }}" class="{{ $isActive ? 'active' : '' }}" @if ($isActive) aria-current="page" @endif>{{ $label }}</a></li>
