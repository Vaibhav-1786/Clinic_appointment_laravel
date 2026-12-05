{{-- Patient-visible note. $a = appointment, $pvn = PatientVisibleNote|null. Separate from the internal consultation note above. --}}
@php($canWrite = in_array($a->status, \App\Services\Clinical\PatientVisibleNoteService::WRITABLE, true))
<section class="card mb-4" id="patient-note" aria-labelledby="h-pnote"><div class="card-body">
    <h2 class="h5" id="h-pnote"><i class="bi bi-person-lines-fill me-1 text-brand" aria-hidden="true"></i>Note for the patient
        @if ($pvn)<span class="badge text-bg-{{ ['published' => 'success', 'withdrawn' => 'secondary', 'draft' => 'warning'][$pvn->status] }} align-middle" data-testid="pvn-status">{{ ucfirst($pvn->status) }}</span>@if ($pvn->hasUnpublishedChanges())<span class="badge text-bg-info align-middle">Unpublished changes</span>@endif @endif</h2>
    <div class="alert alert-info small py-2" role="note">This is a <strong>separate</strong> text the patient can read, written by you. It is <strong>not</strong> copied from your internal consultation note, and the patient sees nothing until you approve and publish it. Do not paste internal clinical notes here.</div>
    @if ($pvn && $pvn->status === 'published')<p class="small text-body-secondary">Patient currently sees version {{ $pvn->published_version }}, published {{ $pvn->published_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }}.</p>@endif
    @if ($canWrite)
    <form method="POST" action="{{ route('doctor.patient-notes.save', $a) }}" data-loading>@csrf @method('PUT')
        <div class="mb-2"><label class="form-label small mb-1" for="pn_title">Title</label><input class="form-control form-control-sm @error('title') is-invalid @enderror" id="pn_title" name="title" maxlength="150" required value="{{ old('title', $pvn?->title) }}">@error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="mb-2"><label class="form-label small mb-1" for="pn_body">Text for the patient</label><textarea class="form-control form-control-sm @error('body') is-invalid @enderror" id="pn_body" name="body" rows="4" maxlength="5000" required>{{ old('body', $pvn?->body) }}</textarea>@error('body')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <button class="btn btn-sm btn-primary" type="submit">Save draft</button>
    </form>
    @endif
    @if ($pvn && $pvn->status !== 'published' || ($pvn && $pvn->hasUnpublishedChanges()))
    <form method="POST" action="{{ route('doctor.patient-notes.publish', $pvn) }}" class="mt-3 border-top pt-3" data-loading>@csrf
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="approve" value="1" id="pn_ok"><label class="form-check-label small" for="pn_ok">I have reviewed this text and approve it for the patient to read.</label></div>
        <button class="btn btn-sm btn-success" type="submit">{{ $pvn->published_version > 0 ? 'Publish updated version' : 'Approve and publish' }}</button>
    </form>
    @endif
    @if ($pvn && $pvn->status === 'published')
    <form method="POST" action="{{ route('doctor.patient-notes.withdraw', $pvn) }}" class="row g-2 mt-3 border-top pt-3" data-confirm="Withdraw this note? The patient will no longer be able to read it.">@csrf
        <div class="col-md-8"><label class="visually-hidden" for="pn_wr">Reason for withdrawing</label><input class="form-control form-control-sm" id="pn_wr" name="reason" placeholder="Reason for withdrawing" minlength="5" maxlength="250" required></div>
        <div class="col-md-4"><button class="btn btn-sm btn-outline-danger w-100" type="submit">Withdraw from patient</button></div></form>
    @endif
    @if ($pvn)<details class="mt-3"><summary class="small text-body-secondary">History ({{ $pvn->events->count() }})</summary><ul class="small mb-0 mt-1">@foreach ($pvn->events as $e)<li>{{ $e->created_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }} · {{ $e->event }}@if ($e->version) · v{{ $e->version }}@endif · {{ $e->actor_role }}@if ($e->detail) · {{ $e->detail }}@endif</li>@endforeach</ul></details>@endif
</div></section>
