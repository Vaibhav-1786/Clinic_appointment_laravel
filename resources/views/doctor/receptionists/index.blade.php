@extends('layouts.app')
@section('title', __('dashboard.assign_receptionists'))
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">{{ __('dashboard.assign_receptionists') }}</h1>
    <a class="btn btn-outline-primary" href="{{ route('doctor.dashboard') }}">{{ __('nav.dashboard') }}</a>
</div>

@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if (session('credentials'))
    @php($cr = session('credentials'))
    <x-ui.credentials title="Receptionist details (system generated)" :rows="['Receptionist ID' => $cr['receptionist_code'], 'Clinic / Hospital ID' => $cr['clinic_code'], 'Clinic / Hospital' => $cr['clinic_name']]" note="The receptionist sets their own password from the e-mailed link, then logs in with Receptionist ID + Clinic / Hospital ID + password." />
@endif

@if ($clinicId === null)
    <div class="alert alert-warning" role="status">You are not an active member of the clinic you are signed in to, so receptionists cannot be assigned right now.</div>
@else
<p class="text-body-secondary">Choose which receptionists at <strong>{{ $clinic?->name }}</strong> may manage your appointments, queue and walk-ins. Assigning a receptionist who currently covers all doctors or a department switches them to specific-doctor access; the doctors they cover today stay linked, and you can remove the ones you do not want.</p>

<div class="card"><div class="card-body">
    <div class="table-responsive"><table class="table align-middle mb-0"><caption class="visually-hidden">Receptionists at this clinic</caption>
    <thead><tr><th scope="col">Receptionist</th><th scope="col">Details</th><th scope="col">Access type</th><th scope="col">Your access</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
    <tbody>
    @forelse ($receptionists as $r)
        @php($linked = in_array($r->id, $assigned, true))
        <tr>
            <th scope="row">{{ $r->full_name }}<div class="small text-body-secondary fw-normal">{{ $r->receptionist_code }}</div></th>
            <td class="small">
                <span class="text-body-secondary">Clinic ID:</span> {{ $clinic?->clinic_code }}<br>
                @if ($r->user && $r->user->is_active)
                    <span class="badge text-bg-{{ $r->user->password_changed_at ? 'success' : 'warning' }}">{{ $r->user->password_changed_at ? 'Active' : 'Awaiting password setup' }}</span><br>
                @else
                    <span class="badge text-bg-secondary">Inactive</span><br>
                @endif
                @if ($r->mobile){{ $r->mobile }}<br>@endif
                @if ($r->qualification){{ $r->qualification }}<br>@endif
                {{ $r->experience_years !== null ? $r->experience_years.' yr experience' : 'Experience not recorded' }}
                @if ($r->joining_date)<br>Joined {{ $r->joining_date->format('d M Y') }}@endif
            </td>
            <td class="small">{{ match ($r->access_type) { 'ALL' => 'All doctors', 'DEPARTMENT' => 'By department', 'SPECIFIC' => 'Specific doctors', default => $r->access_type } }}</td>
            <td>
                @if ($linked)
                    <span class="badge text-bg-success">Assigned</span>
                @elseif ($r->access_type === 'SPECIFIC')
                    <span class="badge text-bg-secondary">Not assigned</span>
                @else
                    <span class="badge text-bg-info">{{ $r->access_type === 'ALL' ? 'Covered (all doctors)' : 'Covered by department' }}</span>
                @endif
            </td>
            <td class="text-end">
                @if ($linked)
                    <form method="POST" action="{{ route('doctor.receptionists.revoke', $r) }}" data-confirm="Remove {{ $r->full_name }} from your appointments?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" type="submit">Remove<span class="visually-hidden"> {{ $r->full_name }}</span></button></form>
                @else
                    <form method="POST" action="{{ route('doctor.receptionists.assign', $r) }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Assign receptionist<span class="visually-hidden">: {{ $r->full_name }}</span></button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-body-secondary">No active receptionists are registered at this clinic yet.</td></tr>
    @endforelse
    </tbody></table></div>
</div></div>

<div class="card mt-4"><div class="card-body">
    <h2 class="h5">Add a new receptionist</h2>
    <p class="text-body-secondary small">The system generates the Receptionist ID and e-mails a secure password-setup link, and links the receptionist to <strong>{{ $clinic?->name }}</strong> (Clinic / Hospital ID {{ $clinic?->clinic_code ?? 'assigned on save' }}). They can only log in with this clinic's ID.</p>
    <form method="POST" action="{{ route('doctor.receptionists.store') }}" data-loading novalidate>@csrf
        <div class="row g-3">
            <div class="col-md-4"><x-form.input name="full_name" label="Full name" required maxlength="150" /></div>
            <div class="col-md-4"><x-form.input name="email" label="E-mail" type="email" required maxlength="150" autocomplete="off" /></div>
            <div class="col-md-4"><x-form.input name="mobile" label="Mobile number" type="tel" required maxlength="20" /></div>
            <div class="col-md-4"><label class="form-label" for="f_gender">Gender</label><select class="form-select" id="f_gender" name="gender"><option value="">Prefer not to say</option>@foreach (['Male', 'Female', 'Other'] as $g)<option @selected(old('gender') === $g)>{{ $g }}</option>@endforeach</select></div>
            <div class="col-md-4"><x-form.input name="dob" label="Date of birth" type="date" /></div>
            <div class="col-md-4"><x-form.input name="joining_date" label="Joining date" type="date" /></div>
            <div class="col-md-4"><x-form.input name="qualification" label="Qualification" maxlength="150" /></div>
            <div class="col-md-4"><x-form.input name="experience_years" label="Years of experience" type="number" inputmode="numeric" /></div>
            <div class="col-md-4"><x-form.input name="emergency_contact" label="Emergency contact" type="tel" maxlength="20" /></div>
            <div class="col-md-8"><x-form.input name="address" label="Address" maxlength="255" /></div>
            <div class="col-md-4"><x-form.input name="notes" label="Notes" maxlength="500" /></div>
        </div>
        <button class="btn btn-primary" type="submit"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Add receptionist &amp; send setup e-mail</button>
    </form>
</div></div>
@endif
@endsection
