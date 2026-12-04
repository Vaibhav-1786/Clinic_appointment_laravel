<?php

namespace App\Http\Controllers\Receptionist;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CareChecklistItem;
use App\Services\Clinical\CareChecklistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Front-desk view: ONLY administrative checklist items of appointments in the receptionist's scope; status changes only. */
class ChecklistController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly CareChecklistService $service) {}

    public function show(Appointment $appointment): View
    {
        $this->authorize('recordVitals', $appointment);
        $items = CareChecklistItem::query()->where('appointment_id', $appointment->id)->where('category', 'administrative')->orderBy('id')->get();

        return view('receptionist.checklist', ['a' => $appointment->load('patient:id,full_name', 'familyMember:id,full_name'), 'items' => $items, 'progress' => CareChecklistService::progress($items)]);
    }

    public function status(Request $request, CareChecklistItem $item): RedirectResponse
    {
        $this->authorize('updateStatus', $item);
        $v = $request->validate(['status' => ['required', Rule::in(CareChecklistItem::STATUSES)], 'reason' => ['nullable', 'string', 'max:250']]);

        return $this->attempt(fn () => $this->service->setStatus($item, $request->user(), $v['status'], $v['reason'] ?? null), 'Checklist updated.');
    }
}
