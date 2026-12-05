@props(['cols' => 4])
{{-- Responsive row of <x-ui.stat-card>. cols: 2, 3, 4 (default) or 6. --}}
<div {{ $attributes->class(['cc-kpi-row', 'cc-kpi-row--'.(int) $cols => (int) $cols !== 4]) }}>{{ $slot }}</div>
