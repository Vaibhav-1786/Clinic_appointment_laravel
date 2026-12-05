<?php

namespace App\Services\Appointments;

use Carbon\CarbonImmutable;

/** One place that answers "what time is it at the clinic?" (honours Carbon::setTestNow in tests). */
final class ClinicTime
{
    public static function zone(): string
    {
        return (string) config('clinicconnect.timezone', 'UTC');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    /** Parse "HH:MM[:SS]" into minutes since midnight, or null when malformed. */
    public static function minutes(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', trim($time), $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    /** minutes since midnight -> "HH:MM:SS" (1440 is rendered as 24:00:00 and must not be stored). */
    public static function fromMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }
}
