{{-- Care checklist for one appointment. $a = appointment, $checklist = items (with events). --}}
@php($progress = \App\Services\Clinical\CareChecklistService::progress($checklist))
@php($open = in_array($a->status, \App\Services\Clinical\CareChecklistService::OPEN_STATUSES, true))
<section class="card mb-4" id="checklist" aria-labelledby="h-checklist"><div class="card-body">
    <h2 class="h5" id="h-checklist"><i class="bi bi-list-check me-1 text-brand" aria-hidden="true"></i>Care checklist
        <span class="badge text-bg-light border align-middle" data-testid="checklist-progress">{{ $progress['completed'] }} of {{ $progress['completed'] + $progress['pending'] }} done @if ($progress['skipped']) · {{ $progress['skipped'] }} skipped @endif</span></h2>
    <div class="progress mb-2" role="progressbar" aria-label="Checklist progress" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="height: .5rem"><div class="progress-bar" style="width: {{ $progress['percent'] }}%"></div></div>
    <p class="small text-body-secondary">A to-do list for the care team. Items are written by you; the system never suggests treatment or tasks.</p>
    @forelse ($checklist as $i)
        <div class="border rounded p-2 mb-2">
            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
                <div>
                    @if ($i->status === 'completed')<span class="badge text-bg-success">Completed</span>@elseif ($i->status === 'skipped')<span class="badge text-bg-secondary">Skipped</span>@else<span class="badge text-bg-warning">Pending</span>@endif
                    <span class="badge text-bg-light border">{{ \App\Models\CareChecklistItem::CATEGORIES[$i->category] ?? $i->category }}</span>
                    <span class="{{ $i->status === 'completed' ? 'text-decoration-line-through' : '' }}">{{ $i->item_text }}</span>
                    @if ($i->due_date)<span class="small text-body-secondary">· due {{ $i->due_date->format('d M Y') }}</span>@endif
                    @if ($i->status === 'skipped')<div class="small text-body-secondary">Reason: {{ $i->skipped_reason }}</div>@endif
                </div>
                @if ($open)
                <div class="d-flex flex-wrap gap-1 d-print-none">
                    @if ($i->status !== 'completed')<form method="POST" action="{{ route('doctor.checklist.status', $i) }}">@csrf<input type="hidden" name="status" value="completed"><button class="btn btn-sm btn-outline-success" type="submit">Complete</button></form>@endif
                    @if ($i->status !== 'pending')<form method="POST" action="{{ route('doctor.checklist.status', $i) }}">@csrf<input type="hidden" name="status" value="pending"><button class="btn btn-sm btn-outline-secondary" type="submit">Reopen</button></form>@endif
                    @if ($i->status === 'pending')
                    <form method="POST" action="{{ route('doctor.checklist.status', $i) }}" class="d-flex gap-1">@csrf<input type="hidden" name="status" value="skipped">
                        <label class="visually-hidden" for="sk{{ $i->id }}">Reason for skipping</label><input class="form-control form-control-sm" id="sk{{ $i->id }}" name="reason" placeholder="Reason to skip" minlength="5" maxlength="250" required>
                        <button class="btn btn-sm btn-outline-secondary" type="submit">Skip</button></form>
                    @endif
                </div>
                @endif
            </div>
            <details class="mt-1"><summary class="small text-body-secondary">History ({{ $i->events->count() }})</summary>
                <ul class="small mb-0 mt-1">@foreach ($i->events as $e)<li>{{ $e->created_at->timezone(\App\Services\Appointments\ClinicTime::zone())->format('d M Y H:i') }} · {{ str_replace('_', ' ', $e->event) }}@if ($e->to_status) → {{ $e->to_status }}@endif · {{ $e->actor_role }} #{{ $e->actor_user_id }}@if ($e->note) · {{ $e->note }}@endif</li>@endforeach</ul></details>
        </div>
    @empty
        <p class="text-body-secondary">No checklist items yet.</p>
    @endforelse
    @if ($open)
    <form method="POST" action="{{ route('doctor.checklist.store', $a) }}" class="row g-2 mt-2 d-print-none" data-loading>@csrf
        <div class="col-12 col-md-5"><label class="form-label small mb-1" for="ci_text">New item</label><input class="form-control form-control-sm @error('item_text') is-invalid @enderror" id="ci_text" name="item_text" maxlength="255" required value="{{ old('item_text') }}">@error('item_text')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="ci_cat">Category</label><select class="form-select form-select-sm" id="ci_cat" name="category">@foreach (\App\Models\CareChecklistItem::CATEGORIES as $k => $l)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><label class="form-label small mb-1" for="ci_due">Due</label><input class="form-control form-control-sm" id="ci_due" type="date" name="due_date" value="{{ old('due_date') }}"></div>
        <div class="col-12 col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100" type="submit">Add</button></div>
    </form>
    @endif
</div></section>
