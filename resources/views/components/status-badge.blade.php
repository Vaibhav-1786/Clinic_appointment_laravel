@props(['status'])
@php
    $map = [
        'CONFIRMED' => 'primary', 'CHECKED_IN' => 'info', 'IN_CONSULTATION' => 'warning', 'COMPLETED' => 'success', 'CANCELLED' => 'secondary', 'NO_SHOW' => 'danger',
        'PENDING' => 'warning', 'UNDER_REVIEW' => 'info', 'MORE_INFORMATION_REQUIRED' => 'warning', 'VERIFIED' => 'success', 'APPROVED' => 'success', 'REJECTED' => 'danger', 'RESCHEDULED' => 'primary',
        'WAITING' => 'secondary', 'CALLED' => 'info', 'IN CONSULTATION' => 'warning', 'NO SHOW' => 'danger', 'SKIPPED' => 'dark', 'HIGH' => 'danger', 'MEDIUM' => 'warning', 'LOW' => 'success', 'QUEUED' => 'info', 'SENT' => 'primary', 'FAILED' => 'danger', 'SKIPPED_' => 'secondary', 'PENDING_APPROVAL' => 'warning', 'DISPATCHING' => 'info', 'NOTIFIED' => 'warning', 'BOOKED' => 'success', 'EXPIRED' => 'dark', 'ACKNOWLEDGED' => 'warning', 'RESOLVED' => 'success',
    ];
    $color = $map[strtoupper((string) $status)] ?? 'secondary';
@endphp
{{-- The text label is always shown: colour is never the only signal. --}}
<span class="badge text-bg-{{ $color }}">{{ ucwords(strtolower(str_replace('_', ' ', $status))) }}</span>
