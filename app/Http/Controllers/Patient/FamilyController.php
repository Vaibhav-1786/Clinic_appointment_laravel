<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Concerns\HandlesBookingErrors;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\FamilyMemberRequest;
use App\Models\Appointment;
use App\Models\FamilyMember;
use App\Services\Appointments\BookingException;
use App\Services\Patients\FamilyMemberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FamilyController extends Controller
{
    use HandlesBookingErrors;

    public function __construct(private readonly FamilyMemberService $family) {}

    public function index(Request $request): View
    {
        $patientId = $request->user()->patient->id;
        $showRemoved = $request->boolean('removed');

        return view('patient.family.index', [
            'members' => FamilyMember::query()->where('patient_id', $patientId)->when(! $showRemoved, fn ($q) => $q->where('is_active', 1))
                ->orderByDesc('is_active')->orderBy('full_name')->paginate(12)->withQueryString(),
            'showRemoved' => $showRemoved,
        ]);
    }

    public function create(): View
    {
        return view('patient.family.form', ['member' => new FamilyMember, 'relationships' => FamilyMemberService::RELATIONSHIPS, 'genders' => FamilyMemberService::GENDERS, 'bloodGroups' => \App\Http\Requests\Patient\UpdateProfileRequest::BLOOD_GROUPS]);
    }

    public function store(FamilyMemberRequest $request): RedirectResponse
    {
        $member = $this->family->create($request->user()->patient, $request->user(), $request->validated());

        return redirect()->route('patient.family.show', $member)->with('status', "{$member->full_name} was added to your family.");
    }

    public function show(FamilyMember $member): View
    {
        $this->authorize('view', $member);

        return view('patient.family.show', [
            'member' => $member,
            'appointments' => Appointment::query()->where('family_member_id', $member->id)->with(['doctor:id,full_name', 'clinic:id,name'])->orderByDesc('appointment_date')->limit(10)->get(),
        ]);
    }

    public function edit(FamilyMember $member): View
    {
        $this->authorize('update', $member);
        abort_unless($member->is_active, 404);

        return view('patient.family.form', ['member' => $member, 'relationships' => FamilyMemberService::RELATIONSHIPS, 'genders' => FamilyMemberService::GENDERS, 'bloodGroups' => \App\Http\Requests\Patient\UpdateProfileRequest::BLOOD_GROUPS]);
    }

    public function update(FamilyMemberRequest $request, FamilyMember $member): RedirectResponse
    {
        $this->authorize('update', $member);
        try {
            $this->family->update($member, $request->user(), $request->validated());
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('patient.family.show', $member)->with('status', 'Family member updated.');
    }

    public function destroy(Request $request, FamilyMember $member): RedirectResponse
    {
        $this->authorize('delete', $member);
        try {
            $this->family->deactivate($member, $request->user());
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('patient.family.index')->with('status', "{$member->full_name} was removed. Past appointments are kept.");
    }
}
