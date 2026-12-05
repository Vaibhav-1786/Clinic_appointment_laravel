@props(['status'])
@php
    $map = ['DRAFT' => ['secondary', 'Draft'], 'ISSUED' => ['primary', 'Issued'], 'PARTIALLY_PAID' => ['warning', 'Partially paid'], 'PAID' => ['success', 'Paid'], 'VOID' => ['dark', 'Void'], 'REFUNDED' => ['info', 'Refunded (legacy)'],
        'PENDING' => ['warning', 'Pending'], 'APPROVED' => ['success', 'Approved'], 'REJECTED' => ['danger', 'Rejected'], 'CANCELLED' => ['secondary', 'Cancelled']];
    [$color, $label] = $map[$status] ?? ['secondary', ucwords(strtolower(str_replace('_', ' ', $status)))];
@endphp
{{-- The text label is always shown: colour is never the only signal. --}}
<span class="badge text-bg-{{ $color }}">{{ $label }}</span>
