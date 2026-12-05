<?php

namespace App\Services\Clinics;

use App\Models\Doctor;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * THE single authoritative source of a doctor's consultation fee.
 *
 * Pricing model (documented in docs/FEE_AND_CITY_ENHANCEMENTS.md): a doctor has ONE global fee, stored in doctors.consultation_fee
 * (the same column the admin onboarding / application approval already fills). The schema has no clinic-specific price (clinic_doctors
 * carries only the link and its status) and onboarding collects exactly one fee per doctor, so a second fee source would only create conflicts.
 * "Fee at clinic X" therefore means: the doctor's fee, provided the doctor is actually linked to clinic X. A doctor who is NOT linked to the
 * clinic has no fee there (so a fee can never be picked up for the wrong clinic).
 *
 * A fee of NULL or 0.00 means "not set" (0.00 is the column default) and is reported as unavailable, never as a free consultation.
 * All amounts are decimal strings handled through Money (integer paise); no floats.
 */
class DoctorFeeService
{
    public const MAX = '1000000.00';
    public const UNAVAILABLE_LABEL = 'Fee not available';
    public const DISCLAIMER = 'Final invoice may include additional approved services, taxes or other applicable charges.';

    public function __construct(private readonly AuditLogger $audit) {}

    /** Decimal string ("800.00") or null when no fee is available for this doctor at this clinic. Read fresh from the database on every call. */
    public function feeAtClinic(int $doctorId, int $clinicId): ?string
    {
        $row = DB::table('clinic_doctors')->join('doctors', 'doctors.id', '=', 'clinic_doctors.doctor_id')
            ->where('clinic_doctors.doctor_id', $doctorId)->where('clinic_doctors.clinic_id', $clinicId)
            ->first(['doctors.consultation_fee']);

        return $row === null ? null : self::usable($row->consultation_fee);
    }

    /** Normalises a stored value: "800", "800.0" -> "800.00"; null / 0 / garbage -> null. */
    public static function usable(string|int|float|null $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        try {
            $paise = Money::toPaise(is_float($stored) ? number_format($stored, 2, '.', '') : (string) $stored);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $paise > 0 ? Money::fromPaise($paise) : null;
    }

    /** "₹800.00" or "Fee not available". */
    public static function label(string|int|float|null $stored): string
    {
        $fee = self::usable($stored);

        return $fee === null ? self::UNAVAILABLE_LABEL : Money::format($fee);
    }

    /**
     * Doctor changes THEIR OWN fee. The doctor row is taken from the authenticated user by the caller (never from a request id),
     * locked, re-read, changed and audited in one transaction.
     *
     * @param  string  $newFee  already validated decimal string (0 .. 1,000,000, at most 2 decimals)
     * @return array{0: string, 1: string} [old, new] as "0.00" strings
     */
    public function update(Doctor $doctor, User $actor, string $newFee): array
    {
        $new = Money::fromPaise(Money::toPaise($newFee));
        if (Money::toPaise($new) < 0 || Money::toPaise($new) > Money::toPaise(self::MAX)) {
            throw new InvalidArgumentException('Fee out of range.');
        }

        return DB::transaction(function () use ($doctor, $actor, $new) {
            $locked = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->user_id === (int) $actor->id, 403);   // defence in depth: only the doctor's own account
            $old = Money::fromPaise(Money::toPaise($locked->getRawOriginal('consultation_fee') ?? '0.00'));
            if ($old !== $new) {
                $locked->forceFill(['consultation_fee' => $new])->save();
                $this->audit->log($actor->id, 'doctor', 'DOCTOR_FEE_UPDATED', "Consultation fee changed from {$old} to {$new} INR (doctor {$locked->doctor_code})");
            }

            return [$old, $new];
        });
    }
}
