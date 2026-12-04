<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Doctor;
use App\Services\Doctor\DoctorQrService;
use App\Services\Doctor\DoctorVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admin decision screen for doctor verification badges. The route group is role:admin; the policy and the service re-check it. */
class DoctorVerificationController extends Controller
{
    public function __construct(private readonly DoctorVerificationService $service, private readonly DoctorQrService $qr) {}

    public function index(Request $request): View
    {
        $f = $request->validate(['state' => 'nullable|in:PENDING,VERIFIED,REJECTED', 'q' => 'nullable|string|max:80']);
        $b = fn ($j) => $j->on('b.doctor_id', '=', 'doctors.id')->where('b.badge_type', DoctorVerificationService::BADGE);
        $q = Doctor::query()->leftJoin('doctor_verification_badges as b', $b)
            ->select('doctors.id', 'doctors.full_name', 'doctors.specialization', 'doctors.is_active', 'b.is_granted as badge_granted', 'b.revoked_at as badge_revoked_at', 'b.id as badge_id')
            ->when(($f['state'] ?? null) === 'VERIFIED', fn ($x) => $x->where('b.is_granted', 1)->whereNull('b.revoked_at'))
            ->when(($f['state'] ?? null) === 'REJECTED', fn ($x) => $x->whereNotNull('b.id')->where(fn ($y) => $y->where('b.is_granted', 0)->orWhereNotNull('b.revoked_at')))
            ->when(($f['state'] ?? null) === 'PENDING', fn ($x) => $x->whereNull('b.id'))
            ->when(! empty($f['q']), function ($x) use ($f) {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $f['q']).'%';
                $x->where('doctors.full_name', 'like', $term);
            })
            ->orderBy('doctors.full_name')->orderBy('doctors.id');

        return view('admin.doctors.index', ['doctors' => $q->paginate(25)->withQueryString(), 'f' => $f]);
    }

    public function show(Doctor $doctor): View
    {
        $this->authorize('viewVerification', $doctor);
        $doctor->load('user:id,is_active');
        $history = AuditLog::query()->where('action', 'like', 'DOCTOR_VERIF%')->where(fn ($w) => $w->where('description', "doctor=#{$doctor->id}")->orWhere('description', 'like', "doctor=#{$doctor->id}:%")->orWhere('description', 'like', "doctor=#{$doctor->id} (%"))->orderByDesc('id')->limit(10)->get(['action', 'description', 'created_at']);

        return view('admin.doctors.show', [
            'doctor' => $doctor, 'state' => $this->service->state($doctor),
            'documents' => $doctor->doctorDocuments()->orderByDesc('id')->get(),
            'clinics' => DB::table('clinic_doctors')->join('clinics', 'clinics.id', '=', 'clinic_doctors.clinic_id')->where('clinic_doctors.doctor_id', $doctor->id)
                ->orderBy('clinics.name')->get(['clinics.id', 'clinics.name', 'clinic_doctors.status']),
            'hasVerifiedDocument' => $this->service->hasVerifiedDocument($doctor),
            'qr' => $doctor->doctorQrProfile, 'history' => $history,
        ]);
    }

    public function verify(Request $request, Doctor $doctor): RedirectResponse
    {
        $this->authorize('verify', $doctor);
        $data = $request->validate(['note' => 'nullable|string|max:500', 'manual' => 'nullable|boolean']);
        try {
            $this->service->verify($doctor, $request->user(), $data['note'] ?? null, (bool) ($data['manual'] ?? false));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('admin.doctors.show', $doctor)->with('status', 'Doctor verified. The badge is now visible.');
    }

    public function reject(Request $request, Doctor $doctor): RedirectResponse
    {
        $this->authorize('verify', $doctor);
        $data = $request->validate(['reason' => 'required|string|max:255']);
        try {
            $this->service->reject($doctor, $request->user(), $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('admin.doctors.show', $doctor)->with('status', 'Verification declined. No badge is shown.');
    }
}
