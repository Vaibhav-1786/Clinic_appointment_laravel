<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Models\ClinicDoctor;
use App\Models\ClinicHoliday;
use App\Models\Doctor;
use App\Models\DoctorAvailability;
use App\Models\DoctorBreak;
use App\Models\DoctorLeave;
use Carbon\CarbonImmutable;

/**
 * Generates bookable slots.
 *
 * Rules preserved from the original services/slots.py:
 *  - nothing for past dates; nothing on a day the doctor has a leave row;
 *  - slot length = doctors.appointment_duration_minutes (default 15);
 *  - slots come from the doctor's weekly windows for THIS clinic (day_of_week 0 = Monday);
 *    several windows in a day are shifts, the gap between them is a break;
 *  - a slot is taken when the doctor already has an appointment that is not CANCELLED/NO_SHOW
 *    on that date - at ANY clinic, because a doctor cannot be in two places;
 *  - on today's date slots that have already started are not available.
 * Added in Milestone 4 (NOT in the original): explicit breaks, clinic holidays, honouring
 * is_active on windows, an active doctor<->clinic link, and INTERVAL overlap (not just identical start).
 */
class SlotService
{
    /**
     * @return list<array{start: string, end: string, label: string, available: bool, reason: ?string}>
     */
    public function slots(int $doctorId, int $clinicId, string $date, ?int $ignoreAppointmentId = null, bool $lockBooked = false): array
    {
        $day = $this->parseDate($date);
        if (! $day || $day->lt(ClinicTime::today())) {
            return [];
        }
        if (! $this->doctorServesClinic($doctorId, $clinicId)) {
            return [];
        }
        if (ClinicHoliday::query()->where('clinic_id', $clinicId)->whereDate('holiday_date', $day->toDateString())->exists()) {
            return [];
        }
        if (DoctorLeave::query()->where('doctor_id', $doctorId)->whereDate('leave_date', $day->toDateString())->exists()) {
            return [];
        }

        $duration = $this->duration($doctorId);
        $dow = $day->dayOfWeekIso - 1;                                  // 0 = Monday, like the original
        $windows = DoctorAvailability::query()
            ->where('doctor_id', $doctorId)->where('clinic_id', $clinicId)->where('day_of_week', $dow)->where('is_active', 1)
            ->orderBy('start_time')->get(['start_time', 'end_time']);
        if ($windows->isEmpty()) {
            return [];
        }
        $breaks = DoctorBreak::query()->where('doctor_id', $doctorId)->where('clinic_id', $clinicId)->where('day_of_week', $dow)
            ->get(['start_time', 'end_time'])
            ->map(fn ($b) => [ClinicTime::minutes($b->start_time), ClinicTime::minutes($b->end_time)])->all();

        $booked = $this->bookedIntervals($doctorId, $day->toDateString(), $duration, $ignoreAppointmentId, $lockBooked);
        $nowMinutes = $day->isSameDay(ClinicTime::today()) ? ClinicTime::now()->hour * 60 + ClinicTime::now()->minute : -1;

        $slots = [];
        foreach ($windows as $w) {
            $from = ClinicTime::minutes($w->start_time);
            $to = ClinicTime::minutes($w->end_time);
            if ($from === null || $to === null || $to <= $from) {
                continue;                                                // malformed legacy row: never invent slots from it
            }
            for ($start = $from; $start + $duration <= $to; $start += $duration) {
                $end = $start + $duration;
                if ($this->overlapsAny($start, $end, $breaks)) {
                    continue;                                            // inside a break: not offered at all
                }
                $key = $start;
                $reason = null;
                if ($start <= $nowMinutes) {
                    $reason = 'past';
                } elseif ($this->overlapsAny($start, $end, $booked)) {
                    $reason = 'booked';
                }
                $slots[$key] = [
                    'start' => ClinicTime::fromMinutes($start),
                    'end' => ClinicTime::fromMinutes($end),
                    'label' => substr(ClinicTime::fromMinutes($start), 0, 5),
                    'available' => $reason === null,
                    'reason' => $reason,
                ];
            }
        }
        ksort($slots);

        return array_values($slots);
    }

    /** The generated slot starting exactly at $time, or null when no such slot exists. */
    public function find(int $doctorId, int $clinicId, string $date, string $time, ?int $ignoreAppointmentId = null, bool $lockBooked = false): ?array
    {
        $minutes = ClinicTime::minutes($time);
        if ($minutes === null) {
            return null;
        }
        $wanted = ClinicTime::fromMinutes($minutes);
        foreach ($this->slots($doctorId, $clinicId, $date, $ignoreAppointmentId, $lockBooked) as $slot) {
            if ($slot['start'] === $wanted) {
                return $slot;
            }
        }

        return null;
    }

    public function duration(int $doctorId): int
    {
        $d = (int) Doctor::query()->whereKey($doctorId)->value('appointment_duration_minutes');

        return $d > 0 ? $d : (int) config('clinicconnect.appointments.default_duration_minutes', 15);
    }

    public function doctorServesClinic(int $doctorId, int $clinicId): bool
    {
        return ClinicDoctor::query()->where('doctor_id', $doctorId)->where('clinic_id', $clinicId)->where('status', 'active')->exists();
    }

    /**
     * Minute-intervals of the doctor's appointments that hold a slot on a date (ANY clinic).
     * Legacy rows without end_time are treated as start + the doctor's current duration.
     *
     * @return list<array{0:int,1:int}>
     */
    public function bookedIntervals(int $doctorId, string $date, int $fallbackDuration, ?int $ignoreId = null, bool $lock = false): array
    {
        $q = Appointment::query()->where('doctor_id', $doctorId)->whereDate('appointment_date', $date)->holdingSlot();
        if ($ignoreId) {
            $q->whereKeyNot($ignoreId);
        }
        if ($lock) {
            $q->lockForUpdate();     // locking read = latest committed data, whatever the transaction snapshot is
        }

        return $q->get(['appointment_time', 'end_time'])->map(function ($a) use ($fallbackDuration) {
            $s = ClinicTime::minutes($a->appointment_time) ?? 0;
            $e = $a->end_time ? ClinicTime::minutes($a->end_time) : null;

            return [$s, $e ?? ($s + $fallbackDuration)];
        })->all();
    }

    /** The overlap rule from the spec: existing_start < requested_end AND existing_end > requested_start. */
    public function overlapsAny(int $start, int $end, array $intervals): bool
    {
        foreach ($intervals as [$s, $e]) {
            if ($s < $end && $e > $start) {
                return true;
            }
        }

        return false;
    }

    public function parseDate(string $date): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        try {
            $d = CarbonImmutable::createFromFormat('!Y-m-d', $date, ClinicTime::zone());
        } catch (\Throwable) {
            return null;
        }

        return $d && $d->format('Y-m-d') === $date ? $d : null;
    }
}
