<div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
    <div><h1 class="h4 mb-0">{{ $settings->legal_name ?: $invoice->clinic->name }}</h1>
        <div class="small text-body-secondary">{{ $invoice->clinic->name }}@if ($invoice->clinic->clinic_code) &middot; {{ $invoice->clinic->clinic_code }}@endif</div>
        @if ($settings->gst_enabled && $settings->gstin)<div class="small">GSTIN: {{ $settings->gstin }}</div>@endif</div>
    <div class="text-end">{{ $title }}</div>
</div>
