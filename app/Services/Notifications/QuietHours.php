<?php

namespace App\Services\Notifications;

use App\Services\Appointments\ClinicTime;
use Carbon\CarbonImmutable;

/** Quiet hours are wall-clock times in the clinic timezone and may cross midnight (e.g. 22:00 - 07:00). They only hold back E-MAIL. */
final class QuietHours
{
    public static function isQuiet(?string $start, ?string $end, ?CarbonImmutable $at = null): bool
    {
        $s = ClinicTime::minutes($start);
        $e = ClinicTime::minutes($end);
        if ($s === null || $e === null || $s === $e) {
            return false;
        }
        $at ??= ClinicTime::now();
        $m = $at->hour * 60 + $at->minute;

        return $s < $e ? ($m >= $s && $m < $e) : ($m >= $s || $m < $e);
    }

    /** The next moment the quiet window ends (only meaningful when isQuiet() is true). */
    public static function endsAt(?string $end, ?CarbonImmutable $at = null): CarbonImmutable
    {
        $at ??= ClinicTime::now();
        $e = ClinicTime::minutes($end) ?? 0;
        $candidate = $at->startOfDay()->addMinutes($e);

        return $candidate->gt($at) ? $candidate : $candidate->addDay();
    }
}
