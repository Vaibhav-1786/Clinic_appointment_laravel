<?php

namespace App\Services\Admin;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Admin analytics dashboard (Phase 9). Reads existing appointment, billing,
 * OPD and patient data only — no new tables, no fabricated figures. Every
 * financial figure is clearly labelled: invoice totals (what was charged),
 * amount_paid (what was actually recorded as received) and amount_refunded
 * are three different numbers and are never collapsed into one "revenue".
 */
class AnalyticsService
{
    public function summary(?Carbon $from, ?Carbon $to, ?int $clinicId = null, ?int $doctorId = null): array
    {
        $from ??= now()->subDays(30)->startOfDay();
        $to ??= now()->endOfDay();

        return [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'appointments' => $this->appointmentMetrics($from, $to, $clinicId, $doctorId),
            'patients' => $this->patientMetrics($from, $to),
            'clinics' => $this->clinicMetrics(),
            'billing' => $this->billingMetrics($from, $to, $clinicId),
            'queue' => $this->queueMetrics($from, $to, $clinicId),
        ];
    }

    private function scoped($query, ?int $clinicId, ?int $doctorId, string $clinicCol = 'clinic_id', string $doctorCol = 'doctor_id')
    {
        if ($clinicId) {
            $query->where($clinicCol, $clinicId);
        }
        if ($doctorId) {
            $query->where($doctorCol, $doctorId);
        }

        return $query;
    }

    private function appointmentMetrics(Carbon $from, Carbon $to, ?int $clinicId, ?int $doctorId): array
    {
        $base = fn () => $this->scoped(
            DB::table('appointments')->whereBetween('created_at', [$from, $to]),
            $clinicId, $doctorId
        );

        return [
            'total' => (clone $base())->count(),
            'completed' => (clone $base())->where('status', 'COMPLETED')->count(),
            'cancelled' => (clone $base())->where('status', 'CANCELLED')->count(),
            'no_show' => (clone $base())->where('status', 'NO_SHOW')->count(),
            'by_doctor' => (clone $base())->select('doctor_id', DB::raw('count(*) as total'))
                ->groupBy('doctor_id')->orderByDesc('total')->limit(20)->get(),
            'by_clinic' => (clone $base())->select('clinic_id', DB::raw('count(*) as total'))
                ->groupBy('clinic_id')->orderByDesc('total')->limit(20)->get(),
            'trend_daily' => (clone $base())->select(DB::raw('DATE(created_at) as d'), DB::raw('count(*) as total'))
                ->groupBy('d')->orderBy('d')->get(),
        ];
    }

    private function patientMetrics(Carbon $from, Carbon $to): array
    {
        $totalPatients = DB::table('patients')->count();
        $newPatients = DB::table('patients')->whereBetween('created_at', [$from, $to])->count();
        $returning = DB::table('appointments')
            ->whereBetween('created_at', [$from, $to])
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();

        return ['total_registered' => $totalPatients, 'new_in_range' => $newPatients, 'returning_in_range' => $returning];
    }

    private function clinicMetrics(): array
    {
        return [
            'active_clinics' => DB::table('clinics')->where('status', 'active')->count(),
            'active_doctors' => DB::table('doctors')->where('is_active', 1)->count(),
            'active_receptionists' => DB::table('receptionists')->where('is_active', 1)->count(),
        ];
    }

    private function billingMetrics(Carbon $from, Carbon $to, ?int $clinicId): array
    {
        $invoices = $this->scoped(DB::table('invoices')->whereBetween('created_at', [$from, $to]), $clinicId, null);

        // Terminology kept explicit: gross charges vs. recorded payments vs. refunds.
        // None of these are claimed to be settled bank revenue (payments.status =
        // 'Paid' only means the clinic RECORDED a payment, not that funds cleared).
        return [
            'gross_charges_total_amount' => (float) (clone $invoices)->sum('total_amount'),
            'amount_recorded_paid' => (float) (clone $invoices)->sum('amount_paid'),
            'amount_refunded' => (float) (clone $invoices)->sum('amount_refunded'),
            'outstanding_balance_due' => (float) (clone $invoices)->sum('balance_due'),
            'by_clinic' => (clone $invoices)->select('clinic_id', DB::raw('sum(total_amount) as gross'), DB::raw('sum(amount_paid) as recorded_paid'))
                ->groupBy('clinic_id')->get(),
        ];
    }

    private function queueMetrics(Carbon $from, Carbon $to, ?int $clinicId): array
    {
        // opd_queue has no created_at/timestamps; check_in_time is its event timestamp.
        $q = $this->scoped(DB::table('opd_queue')->whereBetween('check_in_time', [$from, $to]), $clinicId, null);

        $completedWithTimes = (clone $q)->where('status', 'Completed')
            ->whereNotNull('called_at')->whereNotNull('status_changed_at')->get();

        // Waiting time is only computed where both reliable timestamps exist —
        // never estimated or backfilled.
        $avgWaitMinutes = $completedWithTimes->isEmpty() ? null : round(
            $completedWithTimes->avg(fn ($r) => Carbon::parse($r->called_at)->diffInMinutes(Carbon::parse($r->status_changed_at))), 1
        );

        return [
            'total_tokens' => (clone $q)->count(),
            'completed' => (clone $q)->where('status', 'Completed')->count(),
            'missed' => (clone $q)->where('status', 'No Show')->count(),
            'walk_ins' => (clone $q)->where('visit_type', 'WALK-IN')->count(),
            'average_wait_minutes' => $avgWaitMinutes,
            'average_wait_minutes_sample_size' => $completedWithTimes->count(),
        ];
    }
}
