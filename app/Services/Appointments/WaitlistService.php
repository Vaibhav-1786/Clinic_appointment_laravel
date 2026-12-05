<?php

namespace App\Services\Appointments;

use App\Models\AppointmentWaitlistEntry;
use App\Models\FamilyMember;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Patients\PatientLocationScope;

/** Waitlist rules from the original waitlist.py (join / cancel / notify / claim). */
class WaitlistService
{
    public function __construct(
        private readonly SlotService $slots,
        private readonly BookingService $booking,
        private readonly AppointmentNotifier $notifier,
        private readonly AuditLogger $audit,
        private readonly PatientLocationScope $location,
    ) {}

    public function join(Patient $patient, User $actor, array $d): AppointmentWaitlistEntry
    {
        $this->location->assertClinicAllowed($patient, (int) $d['clinic_id']);   // patient's own city only
        if (! $this->slots->doctorServesClinic((int) $d['doctor_id'], (int) $d['clinic_id'])) {
            throw new BookingException('Doctor is not associated with this clinic');
        }
        if (! empty($d['family_member_id']) && ! FamilyMember::query()->whereKey($d['family_member_id'])->where('patient_id', $patient->id)->where('is_active', 1)->exists()) {
            throw new BookingException('Family member not found');
        }
        $date = $this->slots->parseDate((string) $d['preferred_date']);
        if (! $date) {
            throw new BookingException('preferred_date must be YYYY-MM-DD');
        }
        if ($date->lt(ClinicTime::today())) {
            throw new BookingException('Preferred date cannot be in the past');
        }
        $from = ClinicTime::minutes($d['preferred_time_start']);
        $to = ClinicTime::minutes($d['preferred_time_end']);
        if ($from === null || $to === null || $from >= $to) {
            throw new BookingException('preferred_time_start must be before preferred_time_end');
        }
        $exists = AppointmentWaitlistEntry::query()->where('patient_id', $patient->id)->where('doctor_id', $d['doctor_id'])
            ->where('clinic_id', $d['clinic_id'])->whereDate('preferred_date', $date->toDateString())->whereIn('status', ['WAITING', 'NOTIFIED'])->exists();
        if ($exists) {
            throw new BookingException('You are already on the waitlist for this doctor on this date', BookingException::CONFLICT);
        }

        $entry = new AppointmentWaitlistEntry([
            'patient_id' => $patient->id, 'family_member_id' => $d['family_member_id'] ?? null,
            'doctor_id' => $d['doctor_id'], 'clinic_id' => $d['clinic_id'], 'preferred_date' => $date->toDateString(),
            'preferred_time_start' => ClinicTime::fromMinutes($from), 'preferred_time_end' => ClinicTime::fromMinutes($to),
            'appointment_type' => $d['appointment_type'] ?? 'General', 'reason' => $d['reason'] ?? '',
        ]);
        $entry->forceFill(['status' => 'WAITING'])->save();
        $this->audit->log($actor->id, 'patient', 'WAITLIST_JOINED', "Waitlist #{$entry->id}");

        return $entry;
    }

    public function cancel(AppointmentWaitlistEntry $entry, User $actor): void
    {
        $n = AppointmentWaitlistEntry::query()->whereKey($entry->id)->whereIn('status', ['WAITING', 'NOTIFIED'])->update(['status' => 'CANCELLED']);
        if ($n !== 1) {
            throw BookingException::conflict("Cannot cancel an entry in status {$entry->refresh()->status}");
        }
        $this->audit->log($actor->id, 'patient', 'WAITLIST_CANCELLED', "Waitlist #{$entry->id}");
    }

    /** @return \App\Models\Appointment|null null = slot just taken, entry is WAITING again */
    public function claim(AppointmentWaitlistEntry $entry, User $actor)
    {
        return $this->booking->bookFromWaitlist($entry, $actor);
    }

    /** Receptionist action. */
    public function notifyManually(AppointmentWaitlistEntry $entry, User $actor): void
    {
        $n = AppointmentWaitlistEntry::query()->whereKey($entry->id)->where('status', 'WAITING')->update(['status' => 'NOTIFIED', 'notified_at' => now()]);
        if ($n !== 1) {
            throw BookingException::conflict("Cannot notify an entry in status {$entry->refresh()->status}");
        }
        $this->notifier->waitlistAvailable($entry->refresh());
        $this->audit->log($actor->id, 'receptionist', 'WAITLIST_NOTIFIED_MANUAL', "Waitlist #{$entry->id}");
    }

    /**
     * Called when a slot is freed: the earliest WAITING entry whose window covers that time is notified
     * (same single-entry behaviour as the original check_waitlist_on_cancellation()).
     */
    public function notifyNext(int $doctorId, int $clinicId, string $date, string $time): void
    {
        $minutes = ClinicTime::minutes($time);
        if ($minutes === null) {
            return;
        }
        $t = ClinicTime::fromMinutes($minutes);
        $entry = AppointmentWaitlistEntry::query()->where('doctor_id', $doctorId)->where('clinic_id', $clinicId)
            ->whereDate('preferred_date', $date)->where('status', 'WAITING')
            ->where('preferred_time_start', '<=', $t)->where('preferred_time_end', '>=', $t)
            ->orderBy('created_at')->orderBy('id')->first();
        if (! $entry) {
            return;
        }
        $n = AppointmentWaitlistEntry::query()->whereKey($entry->id)->where('status', 'WAITING')->update(['status' => 'NOTIFIED', 'notified_at' => now()]);
        if ($n === 1) {                                   // only the process that flipped the status notifies
            $this->notifier->waitlistAvailable($entry->refresh());
        }
    }
}
