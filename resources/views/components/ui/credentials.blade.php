@props(['title', 'rows', 'note' => null])
{{-- One-time details card (public IDs only - never a password or token). Values come from flash session data. --}}
<div class="alert alert-success border-success" role="alert" id="credential-card">
    <h2 class="h5">{{ $title }}</h2>
    <dl class="row mb-2">
        @foreach ($rows as $label => $value)
            @if ($value !== null && $value !== '')
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8"><code class="user-select-all fs-6">{{ $value }}</code></dd>
            @endif
        @endforeach
    </dl>
    <p class="small mb-2">{{ $note }}</p>
    <button type="button" class="btn btn-sm btn-outline-success" onclick="window.print()"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
</div>
