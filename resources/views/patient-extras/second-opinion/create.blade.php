@extends('layouts.app')
@section('title', 'Request a second opinion')
@section('content')
<x-breadcrumbs :items="[['Second opinion', route('patient.second-opinions.index')], ['New request', null]]" />
<h1 class="h4">Request a second opinion</h1>
<form method="GET" class="card card-body mb-3" style="max-width:640px"><label class="form-label" for="appointment">1. Choose the visit this is about</label><div class="input-group"><select id="appointment" name="appointment" class="form-select" required><option value="">Select a visit</option>@foreach ($appointments as $a)<option value="{{ $a->id }}" @selected($appointment?->id === $a->id)>{{ $a->appointment_date->format('d M Y') }} - Dr. {{ $a->doctor?->full_name }}</option>@endforeach</select><button class="btn btn-outline-primary" type="submit">Continue</button></div></form>
@if ($appointment)
<form method="POST" action="{{ route('patient.second-opinions.store') }}" data-loading class="card card-body" style="max-width:640px">@csrf<input type="hidden" name="appointment_id" value="{{ $appointment->id }}">
    <div class="mb-3"><label class="form-label" for="target_doctor_id">2. Choose a doctor</label><select id="target_doctor_id" name="target_doctor_id" class="form-select @error('target_doctor_id') is-invalid @enderror" required><option value="">Select</option>@foreach ($doctors as $d)<option value="{{ $d->id }}">Dr. {{ $d->full_name }}</option>@endforeach</select>@error('target_doctor_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div class="mb-3"><label class="form-label" for="reason">3. Why do you want a second opinion?</label><textarea id="reason" name="reason" rows="3" maxlength="2000" class="form-control @error('reason') is-invalid @enderror" required>{{ old('reason') }}</textarea>@error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <fieldset class="mb-3"><legend class="form-label fs-6">4. Records to share (only these will be visible)</legend>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="records[]" value="appointment:{{ $appointment->id }}" id="r_a" checked><label class="form-check-label" for="r_a">Visit details ({{ $appointment->appointment_date->format('d M Y') }})</label></div>
        @foreach ($diagnoses as $x)<div class="form-check"><input class="form-check-input" type="checkbox" name="records[]" value="diagnosis:{{ $x->id }}" id="r_d{{ $x->id }}"><label class="form-check-label" for="r_d{{ $x->id }}">Diagnosis: {{ \Illuminate\Support\Str::limit($x->diagnosis_text, 70) }}</label></div>@endforeach
        @foreach ($prescriptions as $x)<div class="form-check"><input class="form-check-input" type="checkbox" name="records[]" value="prescription:{{ $x->id }}" id="r_p{{ $x->id }}"><label class="form-check-label" for="r_p{{ $x->id }}">Prescription {{ $x->prescription_date }}: {{ $x->prescriptionItems->pluck('medicine_name')->implode(', ') }}</label></div>@endforeach
        @foreach ($vitals as $x)<div class="form-check"><input class="form-check-input" type="checkbox" name="records[]" value="vital:{{ $x->id }}" id="r_v{{ $x->id }}"><label class="form-check-label" for="r_v{{ $x->id }}">Vitals recorded {{ $x->created_at?->format('d M Y') }}</label></div>@endforeach
        @error('records')<div class="text-danger small">{{ $message }}</div>@enderror</fieldset>
    <div class="form-check mb-3"><input class="form-check-input @error('consent') is-invalid @enderror" type="checkbox" name="consent" value="1" id="consent" required><label class="form-check-label" for="consent">I consent to sharing the selected records with this doctor for 30 days, for this review only. I can withdraw this in the Consent vault.</label>@error('consent')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
    <div><button class="btn btn-primary" type="submit">Send request</button></div>
</form>@endif
@endsection
