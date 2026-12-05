@props(['state' => 'PENDING', 'public' => false])
{{-- Verification badge. Public pages show it ONLY for VERIFIED; nothing at all for pending/rejected. --}}
@if ($state === 'VERIFIED')
    <span class="badge text-bg-success" data-verification="VERIFIED"><i class="bi bi-patch-check-fill me-1" aria-hidden="true"></i>Verified doctor</span>
@elseif (! $public && $state === 'REJECTED')
    <span class="badge text-bg-danger" data-verification="REJECTED"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i>Not verified</span>
@elseif (! $public)
    <span class="badge text-bg-warning" data-verification="PENDING"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Verification pending</span>
@endif
