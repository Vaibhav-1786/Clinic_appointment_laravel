@props(['columns'])
{{-- Responsive dashboard table. columns: [['label' => text, 'class' => optional classes, 'sr' => true to hide the label visually], ...]. Slot = <tr> rows. --}}
<div class="table-responsive">
    <table {{ $attributes->class(['table', 'cc-table', 'align-middle', 'mb-0']) }}>
        <thead>
            <tr>
                @foreach ($columns as $col)
                    @php($col = is_array($col) ? $col : ['label' => $col])
                    <th scope="col"@if (! empty($col['class'])) class="{{ $col['class'] }}"@endif>@if (! empty($col['sr']))<span class="visually-hidden">{{ $col['label'] }}</span>@else{{ $col['label'] }}@endif</th>
                @endforeach
            </tr>
        </thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
