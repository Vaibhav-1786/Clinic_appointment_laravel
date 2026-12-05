{{-- Slot picker. Needs: $dateName, $timeName; optional data for doctor/clinic: either fixed ids or selectors (see appointments.js). --}}
@props(['dateName' => 'requested_date', 'timeName' => 'requested_time', 'doctorId' => null, 'clinicId' => null, 'doctorSelector' => null, 'clinicSelector' => null, 'dateLabel' => 'Date', 'idPrefix' => 'sp'])
<div data-slot-picker data-url="{{ route('appointments.slots') }}"
     @if($doctorId) data-doctor-id="{{ $doctorId }}" @endif @if($clinicId) data-clinic-id="{{ $clinicId }}" @endif
     @if($doctorSelector) data-doctor-selector="{{ $doctorSelector }}" @endif @if($clinicSelector) data-clinic-selector="{{ $clinicSelector }}" @endif>
    <div class="mb-3">
        <label for="{{ $idPrefix }}_date" class="form-label">{{ $dateLabel }}</label>
        <input type="date" id="{{ $idPrefix }}_date" name="{{ $dateName }}" class="form-control @error($dateName) is-invalid @enderror"
               value="{{ old($dateName) }}" min="{{ \App\Services\Appointments\ClinicTime::today()->toDateString() }}" required data-slot-date>
        @error($dateName)<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <fieldset class="mb-3">
        <legend class="form-label fs-6">Available times <span class="text-body-secondary small" data-slot-duration></span></legend>
        <div data-slot-status class="text-body-secondary small" role="status" aria-live="polite">Choose a date to see available times.</div>
        <div class="d-flex flex-wrap gap-2 mt-2" data-slot-list></div>
        <input type="hidden" name="{{ $timeName }}" value="{{ old($timeName) }}" data-slot-time>
        @error($timeName)<div class="text-danger small mt-1" role="alert">{{ $message }}</div>@enderror
    </fieldset>
</div>
