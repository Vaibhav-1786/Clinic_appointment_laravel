<?php

namespace App\Services\Doctor;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorQrProfile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\QrCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Doctor QR profile: one stable, unguessable public token per doctor (table doctor_qr_profiles, UNIQUE doctor_id + UNIQUE token).
 * The QR encodes the PUBLIC profile URL only (/d/{token}) - never an internal id, never patient or login data. The token does not
 * change when the profile is edited; it changes only when the doctor regenerates it (the old QR then stops working).
 */
class DoctorQrService
{
    public const TOKEN_PATTERN = '[a-f0-9]{48}';

    public function __construct(private readonly AuditLogger $audit, private readonly DoctorVerificationService $verification) {}

    /** A doctor gets a QR profile when both the doctor record and the login account are active. */
    public function eligible(Doctor $doctor): bool
    {
        return (bool) $doctor->is_active && (bool) ($doctor->user?->is_active);
    }

    /** Idempotent. Returns null for an ineligible doctor. Never creates a second row for the same doctor. */
    public function ensure(Doctor $doctor): ?DoctorQrProfile
    {
        $doctor = Doctor::query()->with('user:id,is_active')->find($doctor->id) ?? $doctor;   // judge eligibility on the stored values, not a half-loaded model
        if (! $this->eligible($doctor)) {
            return null;
        }
        $existing = DoctorQrProfile::query()->where('doctor_id', $doctor->id)->first();
        if ($existing) {
            return $existing;
        }
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DoctorQrProfile::query()->create(['doctor_id' => $doctor->id, 'public_token' => $this->newToken(), 'is_active' => true, 'regenerated_count' => 0])->refresh();
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                // Duplicate: another request created this doctor's row first (or, astronomically rarely, the token collided).
                $row = DoctorQrProfile::query()->where('doctor_id', $doctor->id)->first();
                if ($row) {
                    return $row;
                }
            }
        }

        throw new \RuntimeException('Could not allocate a unique QR token.');
    }

    /** Creates the missing QR profiles for every eligible doctor. @return int rows created */
    public function backfill(): int
    {
        $created = 0;
        Doctor::query()->with('user:id,is_active')->where('is_active', 1)->whereDoesntHave('doctorQrProfile')->orderBy('id')->chunkById(200, function ($doctors) use (&$created) {
            foreach ($doctors as $d) {
                if ($this->ensure($d)) {
                    $created++;
                }
            }
        });

        return $created;
    }

    public function regenerate(Doctor $doctor, User $actor): DoctorQrProfile
    {
        $this->assertOwner($doctor, $actor);
        $qr = $this->ensure($doctor);
        abort_if($qr === null, 403);

        return DB::transaction(function () use ($qr, $doctor, $actor) {
            $row = DoctorQrProfile::query()->whereKey($qr->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['public_token' => $this->newToken(), 'regenerated_count' => $row->regenerated_count + 1])->save();
            $this->audit->log($actor->id, $actor->role, 'DOCTOR_QR_REGENERATED', "doctor=#{$doctor->id}");

            return $row->refresh();
        });
    }

    public function setActive(Doctor $doctor, bool $active, User $actor): DoctorQrProfile
    {
        $this->assertOwner($doctor, $actor);
        $qr = $this->ensure($doctor);
        abort_if($qr === null, 403);
        $qr->forceFill(['is_active' => $active])->save();
        $this->audit->log($actor->id, $actor->role, $active ? 'DOCTOR_QR_ENABLED' : 'DOCTOR_QR_DISABLED', "doctor=#{$doctor->id}");

        return $qr->refresh();
    }

    /** Only the doctor themself manages their QR. */
    private function assertOwner(Doctor $doctor, User $actor): void
    {
        abort_unless($actor->is_active && $actor->role === User::ROLE_DOCTOR && (int) $doctor->user_id === (int) $actor->id, 403);
    }

    /**
     * The validated public base URL (scheme://host[:port], no trailing slash), or null when none is usable.
     * Source: PUBLIC_BASE_URL, else APP_URL. NEVER the request's Host header (an attacker-controlled value would end up printed inside a QR code).
     * Rules: https only (http is accepted only in the local/testing environments); a plain host name or IPv4; optional numeric port;
     * no credentials, path, query or fragment; no localhost/loopback/private literal in production.
     */
    public function baseUrl(): ?string
    {
        $raw = trim((string) (config('clinicconnect.public_base_url') ?: config('app.url')));
        if ($raw === '' || preg_match('/[\s\x00-\x1f\x7f\\\\]/', $raw) === 1) {
            return null;
        }
        $u = parse_url($raw);
        if ($u === false || empty($u['scheme']) || empty($u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])) {
            return null;
        }
        if (isset($u['path']) && $u['path'] !== '' && $u['path'] !== '/') {
            return null;
        }
        $scheme = strtolower($u['scheme']);
        $local = app()->environment(['local', 'testing']);
        if (! ($scheme === 'https' || ($scheme === 'http' && $local))) {
            return null;
        }
        $host = strtolower($u['host']);
        $isIp = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        if (! $isIp && preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) !== 1) {
            return null;
        }
        if (! $local && ($host === 'localhost' || str_ends_with($host, '.localhost') || ($isIp && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) || ! str_contains($host, '.'))) {
            return null;
        }
        $port = $u['port'] ?? null;
        if ($port !== null && ($port < 1 || $port > 65535)) {
            return null;
        }

        return $scheme.'://'.$host.($port !== null && ! (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) ? ':'.$port : '');
    }

    /** Absolute public profile URL, or null when no valid public base URL is configured. Built without the role-scoped URL generator. */
    public function publicUrl(DoctorQrProfile $qr): ?string
    {
        $base = $this->baseUrl();

        return $base === null ? null : $base.'/d/'.$qr->public_token;
    }

    public function svg(DoctorQrProfile $qr, ?string $title = null): ?string
    {
        $url = $this->publicUrl($qr);

        return $url === null ? null : QrCode::svg($url, 4, '#000000', '#ffffff', $title ?? 'QR code for the doctor profile');
    }

    /** The profile behind a public token, or null for a malformed, unknown, disabled or unavailable one (all look identical to the caller). */
    public function resolve(string $token): ?array
    {
        if (preg_match('/^'.self::TOKEN_PATTERN.'$/', $token) !== 1) {
            return null;
        }
        $qr = DoctorQrProfile::query()->where('public_token', $token)->where('is_active', 1)->first();
        $doctor = $qr ? Doctor::query()->with('user:id,is_active')->find($qr->doctor_id) : null;
        if (! $doctor || ! $this->eligible($doctor)) {
            return null;
        }
        $clinics = $this->publicClinics($doctor);
        if ($clinics->isEmpty()) {
            return null;   // not bookable anywhere right now -> nothing meaningful to show publicly
        }

        return ['doctor' => $doctor, 'clinics' => $clinics, 'verified' => $this->verification->isVerified($doctor)];
    }

    /** Only active clinics that are approved and discoverable (the same rule as public clinic discovery). @return Collection<int, Clinic> */
    public function publicClinics(Doctor $doctor): Collection
    {
        return Clinic::query()->where('status', 'active')->where('approval_status', 'APPROVED')
            ->whereIn('id', DB::table('clinic_doctors')->where('doctor_id', $doctor->id)->where('status', 'active')->select('clinic_id'))
            ->with(['city:id,name', 'state:id,name'])->orderBy('name')->get(['id', 'name', 'city_id', 'state_id', 'area_name', 'type']);
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(24));
    }
}
