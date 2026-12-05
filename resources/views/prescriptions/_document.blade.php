<article class="card" aria-labelledby="rx-title">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 border-bottom pb-3 mb-3">
            <div><h1 class="h4 mb-1" id="rx-title">Prescription #{{ $rx->id }}</h1>
                <div class="text-body-secondary">{{ $rx->clinic->name }} · {{ $rx->prescription_date->format('d M Y') }}</div></div>
            <div class="text-end"><span class="badge text-bg-{{ $rx->status === 'finalized' ? 'success' : ($rx->status === 'cancelled' ? 'secondary' : 'warning') }} fs-6">{{ ucfirst($rx->status) }}</span>
                @if ($integrity === 'tampered')<div><span class="badge text-bg-danger mt-1">Integrity check FAILED — do not rely on this document</span></div>
                @elseif ($integrity === 'legacy')<div class="small text-body-secondary mt-1">Issued before integrity hashing existed</div>@endif</div>
        </div>
        <div class="row mb-3">
            <div class="col-sm-6"><div class="small text-body-secondary">Patient</div><div class="fw-semibold">{{ $rx->family_member_id ? (\App\Models\FamilyMember::query()->where('id', $rx->family_member_id)->where('patient_id', $rx->patient_id)->value('full_name') ?? $rx->patient->full_name) : $rx->patient->full_name }}@if ($rx->family_member_id) <span class="small text-body-secondary">(account holder: {{ $rx->patient->full_name }})</span>@endif</div>
                <div class="small">{{ $rx->patient->patient_code }}@if ($rx->patient->dob) · {{ $rx->patient->dob->age }} y @endif @if ($rx->patient->gender) · {{ $rx->patient->gender }}@endif</div></div>
            <div class="col-sm-6"><div class="small text-body-secondary">Prescriber</div><div class="fw-semibold">Dr. {{ $rx->doctor->full_name }}</div><div class="small">{{ $rx->doctor->specialization }}</div></div>
        </div>
        @if ($rx->diagnosis_text)<p><span class="text-body-secondary">Diagnosis:</span> <strong>{{ $rx->diagnosis_text }}</strong></p>@endif
        <div class="table-responsive" tabindex="0" role="region" aria-label="Prescribed medicines (scrollable table)"><table class="table align-middle"><caption class="visually-hidden">Prescribed medicines</caption>
            <thead><tr><th scope="col">Medicine</th><th scope="col">Dose</th><th scope="col">Frequency</th><th scope="col">Duration</th><th scope="col">Food</th><th scope="col">Qty</th></tr></thead>
            <tbody>@foreach ($rx->prescriptionItems as $it)<tr><td><strong>{{ $it->medicine_name }}</strong>@if ($it->instructions)<div class="small text-body-secondary">{{ $it->instructions }}</div>@endif</td>
                <td>{{ $it->dosage ?? '—' }}</td><td>{{ $it->frequency ?? '—' }}</td><td>{{ $it->duration ?? '—' }}</td><td>{{ $it->before_after_food ?? '—' }}</td><td>{{ $it->quantity }}</td></tr>@endforeach</tbody></table></div>
        @if ($rx->notes)<p><span class="text-body-secondary">Advice:</span> {{ $rx->notes }}</p>@endif
        @if ($rx->status === 'cancelled')<div class="alert alert-secondary">This prescription was cancelled on {{ $rx->cancelled_at?->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y') }}. Reason: {{ $rx->cancel_reason }}</div>@endif
        @if ($rx->finalized_at)<p class="small text-body-secondary mb-0">Issued {{ $rx->finalized_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}@if ($rx->content_hash) · Reference <code>{{ substr($rx->content_hash, 0, 12) }}</code>@endif</p>@endif
    </div>
</article>
