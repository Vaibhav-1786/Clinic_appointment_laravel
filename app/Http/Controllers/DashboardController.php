<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\AdminAlert;
use App\Models\Clinic;
use App\Models\DoctorApplication;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Appointments\BookingService;
use App\Services\Appointments\ReceptionistScope;
use App\Services\Clinics\ClinicDiscoveryService;
use App\Services\Appointments\ClinicTime;
use App\Services\Notifications\NotificationCentreService;
use App\Services\Patients\PatientLocationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Role dashboards. Each shows real counts from the database. The feature modules behind them are
 * migrated in later milestones — this is intentionally a minimal shell.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly ClinicDiscoveryService $discovery,
        private readonly NotificationCentreService $notifications,
        private readonly ReceptionistScope $scope,
        private readonly PatientLocationScope $location,
    ) {}

    private const ACTIVE = ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION'];

    public function index(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->role.'.dashboard');
    }

    public function patient(Request $request): View
    {
        $patient = $request->user()->patient;
        $upcoming = Appointment::query()->where('patient_id', $patient?->id)
            ->whereIn('status', self::ACTIVE)->whereDate('appointment_date', '>=', ClinicTime::today()->toDateString())->count();

        // Approved, active clinics/hospitals in the patient's city (newest onboarding shows up here automatically).
        // No saved/valid city = no clinic list at all (the view asks the patient to complete their location); never "all cities".
        $city = $this->location->city($patient);
        $hasCity = $city !== null;
        $nearby = $hasCity ? $this->discovery->search(['state_id' => (int) $city->state_id, 'city_id' => (int) $city->id], 6)->getCollection() : collect();

        // The next few active visits, soonest first (read-only; same filters as the count above).
        $nextAppointments = Appointment::query()->with(['doctor', 'clinic'])->where('patient_id', $patient?->id)
            ->whereIn('status', self::ACTIVE)->whereDate('appointment_date', '>=', ClinicTime::today()->toDateString())
            ->orderBy('appointment_date')->orderBy('appointment_time')->limit(4)->get();

        // Read-only extras, all scoped to this patient account (same ownership rules as the records / appointments pages).
        $pendingRequests = AppointmentRequest::query()->where('patient_id', $patient?->id)->whereIn('status', BookingService::OPEN_REQUEST_STATUSES)->count();
        $recentPrescriptions = Prescription::query()->where('patient_id', $patient?->id)->whereNull('family_member_id')->where('status', '!=', Prescription::STATUS_DRAFT)
            ->with('doctor:id,full_name')->orderByDesc('id')->limit(3)->get();
        $recentVisits = Appointment::query()->with('doctor:id,full_name')->where('patient_id', $patient?->id)->where('status', 'COMPLETED')
            ->orderByDesc('appointment_date')->orderByDesc('appointment_time')->limit(3)->get();
        $unreadNotifications = $this->notifications->unreadCount($request->user(), null);

        return view('dashboards.patient', compact('patient', 'upcoming', 'nearby', 'hasCity', 'nextAppointments', 'pendingRequests', 'recentPrescriptions', 'recentVisits', 'unreadNotifications'));
    }

    public function doctor(Request $request): View
    {
        $doctor = $request->user()->doctor;
        $clinic = Clinic::query()->find($request->session()->get('auth.clinic_id'));
        $today = Appointment::query()->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->whereIn('status', self::ACTIVE)->count();

        $todayList = Appointment::query()->with('patient')->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->whereIn('status', self::ACTIVE)
            ->orderBy('appointment_time')->limit(8)->get();
        $waitingNow = Appointment::query()->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', 'CHECKED_IN')->count();

        // Read-only extras for this doctor at this clinic only.
        $waitingList = Appointment::query()->with('patient:id,full_name')->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', 'CHECKED_IN')->orderBy('appointment_time')->limit(5)->get();
        $completedToday = Appointment::query()->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', 'COMPLETED')->count();
        $onlineToday = Appointment::query()->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->whereIn('status', self::ACTIVE)->where('consultation_mode', 'ONLINE')->count();
        $pendingRequests = AppointmentRequest::query()->where('doctor_id', $doctor?->id)->where('clinic_id', $clinic?->id)->whereIn('status', BookingService::OPEN_REQUEST_STATUSES)->count();
        $unreadNotifications = $this->notifications->unreadCount($request->user(), $clinic?->id);

        return view('dashboards.doctor', compact('doctor', 'clinic', 'today', 'todayList', 'waitingNow', 'waitingList', 'completedToday', 'onlineToday', 'pendingRequests', 'unreadNotifications'));
    }

    public function receptionist(Request $request): View
    {
        $rec = $request->user()->receptionist;
        $clinic = Clinic::query()->find($request->session()->get('auth.clinic_id'));
        $today = Appointment::query()->where('clinic_id', $clinic?->id)->whereDate('appointment_date', ClinicTime::today()->toDateString())
            ->whereIn('status', self::ACTIVE)->count();

        $waitlist = AppointmentWaitlistEntry::query()->where('clinic_id', $clinic?->id)->whereIn('status', ['WAITING', 'NOTIFIED'])->count();

        $openRequests = AppointmentRequest::query()->where('clinic_id', $clinic?->id)->whereIn('status', ['PENDING', 'UNDER_REVIEW'])->count();
        $todayList = Appointment::query()->with(['patient', 'doctor'])->where('clinic_id', $clinic?->id)
            ->whereDate('appointment_date', ClinicTime::today()->toDateString())->whereIn('status', self::ACTIVE)
            ->orderBy('appointment_time')->limit(8)->get();
        $waitingNow = Appointment::query()->where('clinic_id', $clinic?->id)->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', 'CHECKED_IN')->count();

        // Read-only extras, limited to the doctors this receptionist may manage (same rule as the requests page; fails closed).
        $allowed = $rec ? $this->scope->allowedDoctorIds($rec) : [];
        $pendingList = AppointmentRequest::query()->where('clinic_id', $clinic?->id)->whereIn('status', BookingService::OPEN_REQUEST_STATUSES)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->with(['patient:id,full_name', 'doctor:id,full_name', 'familyMember:id,full_name'])
            ->orderBy('requested_date')->orderBy('requested_time')->limit(5)->get();
        $doctorsToday = Appointment::query()->where('clinic_id', $clinic?->id)->whereDate('appointment_date', ClinicTime::today()->toDateString())->whereIn('status', self::ACTIVE)
            ->when($allowed !== null, fn ($q) => $q->whereIn('doctor_id', $allowed))
            ->selectRaw('doctor_id, count(*) as total')->groupBy('doctor_id')->with('doctor:id,full_name,specialization')->orderByDesc('total')->limit(6)->get();
        $completedToday = Appointment::query()->where('clinic_id', $clinic?->id)->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', 'COMPLETED')->count();
        $unreadNotifications = $this->notifications->unreadCount($request->user(), $clinic?->id);

        return view('dashboards.receptionist', compact('rec', 'clinic', 'today', 'waitlist', 'openRequests', 'todayList', 'waitingNow', 'pendingList', 'doctorsToday', 'completedToday', 'unreadNotifications'));
    }

    public function admin(Request $request): View
    {
        $range = in_array($request->query('range'), ['week', 'month', 'year'], true) ? $request->query('range') : 'month';
        $reviewStatuses = [DoctorApplication::STATUS_PENDING, DoctorApplication::STATUS_UNDER_REVIEW, DoctorApplication::STATUS_MORE_INFO];

        return view('dashboards.admin', [
            'range' => $range,
            'overview' => $this->appointmentOverview($range),
            'adminName' => Str::before((string) $request->user()->email, '@'),
            'usersByRole' => User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role'),
            'clinics' => Clinic::query()->where('approval_status', 'APPROVED')->count(),
            'pendingApplications' => DoctorApplication::query()->whereIn('status', $reviewStatuses)->count(),
            // Read-only extras: the applications waiting longest, open alerts, and today's booking volume.
            'recentApplications' => DoctorApplication::query()->whereIn('status', $reviewStatuses)->orderBy('created_at')->orderBy('id')->limit(5)->get(['id', 'full_name', 'clinic_name', 'status', 'created_at']),
            'openAlerts' => AdminAlert::query()->where('is_resolved', 0)->count(),
            // Stage 6: the most urgent open alerts. Only the columns the alerts page already shows to admins (no description, no action URL).
            'recentAlerts' => AdminAlert::query()->where('is_resolved', 0)->orderByRaw("FIELD(severity,'URGENT','ATTENTION','INFORMATION')")->orderByDesc('id')->limit(5)->get(['id', 'severity', 'title', 'created_at']),
            'appointmentsToday' => Appointment::query()->whereDate('appointment_date', ClinicTime::today()->toDateString())->where('status', '!=', 'CANCELLED')->count(),
        ]);
    }

    /**
     * Appointments booked in the selected window (cancelled ones excluded), as ordered [label, count] buckets:
     * one per day for a week or month, one per month for a year. Real rows only; an empty window yields total 0.
     *
     * @return array{buckets: list<array{label: string, count: int}>, total: int, max: int}
     */
    private function appointmentOverview(string $range): array
    {
        $today = ClinicTime::today();
        [$start, $end] = match ($range) {
            'week' => [$today->copy()->startOfWeek(), $today->copy()->endOfWeek()],
            'year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
            default => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
        };

        $perDay = Appointment::query()
            ->whereBetween('appointment_date', [$start->toDateString(), $end->toDateString()])
            ->where('status', '!=', 'CANCELLED')
            ->selectRaw('appointment_date as d, count(*) as c')->groupBy('appointment_date')
            ->pluck('c', 'd')->mapWithKeys(fn ($c, $d) => [substr((string) $d, 0, 10) => (int) $c]);

        $buckets = [];
        if ($range === 'year') {
            for ($m = 1; $m <= 12; $m++) {
                $month = $start->copy()->month($m);
                $key = $month->format('Y-m');
                $buckets[] = ['label' => $month->translatedFormat('M'), 'count' => (int) $perDay->filter(fn ($c, $d) => str_starts_with($d, $key))->sum()];
            }
        } else {
            for ($d = $start; $d->lte($end); $d = $d->addDay()) {
                $buckets[] = ['label' => $range === 'week' ? $d->translatedFormat('D') : $d->format('j'), 'count' => $perDay[$d->toDateString()] ?? 0];
            }
        }
        $total = array_sum(array_column($buckets, 'count'));

        return ['buckets' => $buckets, 'total' => $total, 'max' => max(1, ...array_column($buckets, 'count'))];
    }
}
