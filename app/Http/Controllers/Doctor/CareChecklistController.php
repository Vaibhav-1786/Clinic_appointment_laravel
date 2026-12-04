<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CareChecklistItem;
use App\Services\Clinical\CareChecklistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CareChecklistController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly CareChecklistService $service) {}

    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('clinical', $appointment);
        $v = $request->validate(['item_text' => ['required', 'string', 'max:255'], 'category' => ['required', Rule::in(array_keys(CareChecklistItem::CATEGORIES))], 'due_date' => ['nullable', 'date']]);

        return $this->attempt(fn () => $this->service->add($appointment, $request->user()->doctor, $request->user(), $v), 'Checklist item added.')->withFragment('checklist');
    }

    public function update(Request $request, CareChecklistItem $item): RedirectResponse
    {
        $this->authorize('edit', $item);
        $v = $request->validate(['item_text' => ['required', 'string', 'max:255'], 'category' => ['required', Rule::in(array_keys(CareChecklistItem::CATEGORIES))], 'due_date' => ['nullable', 'date']]);

        return $this->attempt(fn () => $this->service->edit($item, $request->user()->doctor, $request->user(), $v), 'Checklist item updated.')->withFragment('checklist');
    }

    public function status(Request $request, CareChecklistItem $item): RedirectResponse
    {
        $this->authorize('updateStatus', $item);
        $v = $request->validate(['status' => ['required', Rule::in(CareChecklistItem::STATUSES)], 'reason' => ['nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => $this->service->setStatus($item, $request->user(), $v['status'], $v['reason'] ?? null), 'Checklist updated.')->withFragment('checklist');
    }
}
