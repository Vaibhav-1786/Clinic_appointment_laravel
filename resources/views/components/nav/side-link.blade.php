@props(['route', 'label', 'icon', 'match' => null])
@php
    $patterns = $match ?? [$route];
    $isActive = request()->routeIs(...$patterns);
@endphp
<li><a class="cc-side-link {{ $isActive ? 'active' : '' }}" href="{{ route($route) }}" title="{{ $label }}" @if ($isActive) aria-current="page" @endif><i class="bi {{ $icon }}" aria-hidden="true"></i><span class="cc-label">{{ $label }}</span></a></li>
