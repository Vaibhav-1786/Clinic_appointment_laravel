@props(['id', 'label', 'icon', 'match' => []])
@php($isOpen = $match !== [] && request()->routeIs(...$match))
<li>
    <button class="cc-side-link {{ $isOpen ? 'active' : '' }}" type="button" data-side-group data-bs-toggle="collapse" data-bs-target="#side-{{ $id }}" title="{{ $label }}" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="side-{{ $id }}">
        <i class="bi {{ $icon }}" aria-hidden="true"></i><span class="cc-label">{{ $label }}</span><i class="bi bi-chevron-down cc-caret" aria-hidden="true"></i>
    </button>
    <div class="collapse cc-side-collapse {{ $isOpen ? 'show' : '' }}" id="side-{{ $id }}"><ul class="cc-side-sub">{{ $slot }}</ul></div>
</li>
