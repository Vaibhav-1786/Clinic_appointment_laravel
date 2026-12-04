<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\Permission;
use App\Models\Receptionist;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Admin\StaffManagementService;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Staff directory, activation and granular permissions (Phase 7). */
class StaffController extends Controller
{
    public function __construct(
        private readonly StaffManagementService $staff,
        private readonly PermissionService $permissions,
    ) {}

    public function index(Request $request): View
    {
        $f = $request->validate(['search' => 'nullable|string|max:200', 'clinic_id' => 'nullable|integer']);

        $doctors = Doctor::query()->when(! empty($f['search']), fn ($q) => $q->where('full_name', 'like', '%'.$f['search'].'%'))->orderBy('full_name')->paginate(15, ['*'], 'doctors_page')->withQueryString();
        $receptionists = Receptionist::query()
            ->when(! empty($f['clinic_id']), fn ($q) => $q->where('clinic_id', $f['clinic_id']))
            ->when(! empty($f['search']), fn ($q) => $q->where('full_name', 'like', '%'.$f['search'].'%'))
            ->orderBy('full_name')->paginate(15, ['*'], 'receptionists_page')->withQueryString();

        return view('admin.staff.index', ['doctors' => $doctors, 'receptionists' => $receptionists, 'f' => $f]);
    }

    public function toggleDoctor(Request $request, Doctor $doctor): RedirectResponse
    {
        $this->staff->setDoctorActive($doctor, ! $doctor->is_active, $request->user());

        return back()->with('status', 'Doctor status updated.');
    }

    public function toggleReceptionist(Request $request, Receptionist $receptionist): RedirectResponse
    {
        $this->staff->setReceptionistActive($receptionist, ! $receptionist->is_active, $request->user());

        return back()->with('status', 'Receptionist status updated.');
    }

    public function toggleStaffMember(Request $request, StaffMember $staffMember): RedirectResponse
    {
        $this->staff->setStaffMemberActive($staffMember, ! $staffMember->is_active, $request->user());

        return back()->with('status', 'Staff member status updated.');
    }

    public function permissions(User $user): View
    {
        abort_unless(in_array($user->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true), 404);
        $all = Permission::orderBy('category')->get();
        $effective = $this->permissions->effective($user);

        return view('admin.staff.permissions', ['target' => $user, 'permissions' => $all, 'effective' => $effective]);
    }

    public function updatePermission(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'permission_key' => 'required|string|exists:permissions,permission_key',
            'granted' => 'nullable|in:1,0', // null/absent clears the override and falls back to the role default
        ]);

        try {
            $this->staff->setPermission($request->user(), $user, $data['permission_key'], isset($data['granted']) ? (bool) $data['granted'] : null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Permission updated.');
    }
}
