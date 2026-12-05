{{-- Fee for the chosen clinic + doctor, filled by resources/js/appointments.js from the doctors look-up (same authoritative source as billing). --}}
<div class="border rounded p-3 mb-3 bg-body-tertiary small" data-fee-summary role="status" aria-live="polite">
    <div class="fw-semibold mb-1"><i class="bi bi-currency-rupee" aria-hidden="true"></i>Consultation fee</div>
    <div data-fee-line>Select a clinic and a doctor to see the consultation fee.</div>
    <div class="text-body-secondary mt-1">{{ \App\Services\Clinics\DoctorFeeService::DISCLAIMER }}</div>
</div>
