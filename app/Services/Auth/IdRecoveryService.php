<?php

namespace App\Services\Auth;

use App\Mail\IdRecoveryMail;
use App\Models\AccountRecoveryToken;
use App\Models\ClinicDoctor;
use App\Models\Doctor;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Milestone 11: Doctor ID / Receptionist ID / Clinic ID recovery.
 *  - Different from password reset: it never touches passwords, sessions or account state.
 *  - The e-mail carries a single-use link only. The ID is shown once, after the token has been consumed atomically.
 *  - Only the SHA-256 hash of the token is stored. Tokens expire (config clinicconnect.recovery.ttl_minutes, default 30).
 */
class IdRecoveryService
{
    public const PURPOSES = ['doctor_id', 'receptionist_id', 'clinic_id'];
    public const FORM_SLUGS = ['doctor' => 'doctor_id', 'receptionist' => 'receptionist_id', 'clinic' => 'clinic_id'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function ttlMinutes(): int
    {
        return max(5, (int) config('clinicconnect.recovery.ttl_minutes', 30));
    }

    /** Runs inside the queued job. Never throws and never reveals (to the caller) whether an account matched. */
    public function process(string $purpose, string $email): void
    {
        try {
            if (! in_array($purpose, self::PURPOSES, true)) {
                return;
            }
            $user = $this->eligibleUser($purpose, trim($email));
            if (! $user) {
                return;
            }
            $raw = $this->issue($user, $purpose);
            $locale = in_array($user->preferred_language, ['en', 'hi', 'gu'], true) ? $user->preferred_language : 'en';
            Mail::to($user->email)->locale($locale)->send(new IdRecoveryMail($purpose, $this->url($raw), $this->ttlMinutes()));
            $this->audit->log($user->id, $user->role, 'ID_RECOVERY_REQUESTED', "purpose={$purpose}");
        } catch (Throwable $e) {
            Log::error('ID recovery e-mail failed', ['purpose' => $purpose, 'exception' => $e::class]);   // no e-mail / account details
        }
    }

    /** Is this token currently usable? (does not consume it) */
    public function isUsable(string $raw): bool
    {
        return AccountRecoveryToken::query()->where('token_hash', $this->hash($raw))
            ->whereNull('consumed_at')->where('expires_at', '>', now())->exists();
    }

    /**
     * Consumes the token atomically and returns what to show once, or null if invalid/expired/used.
     *
     * @return array{purpose:string, values:list<string>}|null
     */
    public function consume(string $raw): ?array
    {
        $hash = $this->hash($raw);

        return DB::transaction(function () use ($hash) {
            $claimed = DB::table('account_recovery_tokens')->where('token_hash', $hash)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->update(['consumed_at' => now()]);
            if ($claimed !== 1) {
                return null;
            }
            $t = AccountRecoveryToken::query()->where('token_hash', $hash)->first();
            $user = $t ? User::query()->whereKey($t->user_id)->where('is_active', 1)->first() : null;
            $values = $user ? $this->values($user, $t->purpose) : [];
            if ($user) {
                $this->audit->log($user->id, $user->role, 'ID_RECOVERY_USED', "purpose={$t->purpose}");
            }

            return $values === [] ? null : ['purpose' => $t->purpose, 'values' => $values];
        });
    }

    public function prune(): int
    {
        return DB::table('account_recovery_tokens')->where('expires_at', '<', now()->subDay())->delete();
    }

    // ------------------------------------------------------------------ internals

    private function eligibleUser(string $purpose, string $email): ?User
    {
        if ($email === '') {
            return null;
        }
        $role = $purpose === 'doctor_id' ? ['doctor'] : ($purpose === 'receptionist_id' ? ['receptionist'] : ['doctor', 'receptionist']);
        $user = User::query()->where('email', $email)->whereIn('role', $role)->where('is_active', 1)->first();

        return $user && $this->values($user, $purpose) !== [] ? $user : null;
    }

    /** @return list<string> */
    private function values(User $user, string $purpose): array
    {
        if ($user->role === 'doctor') {
            $d = Doctor::query()->where('user_id', $user->id)->where('is_active', 1)->where('verification_status', 'APPROVED')->first();
            if (! $d) {
                return [];
            }
            if ($purpose === 'doctor_id') {
                return array_values(array_filter([(string) $d->doctor_code]));
            }
            if ($purpose === 'clinic_id') {
                $ids = ClinicDoctor::query()->where('doctor_id', $d->id)->where('status', 'active')->pluck('clinic_id');

                return $this->clinicCodes($ids->all());
            }

            return [];
        }
        if ($user->role === 'receptionist') {
            $r = Receptionist::query()->where('user_id', $user->id)->where('is_active', 1)->first();
            if (! $r) {
                return [];
            }
            if ($purpose === 'receptionist_id') {
                return array_values(array_filter([(string) $r->receptionist_code]));
            }
            if ($purpose === 'clinic_id') {
                return $this->clinicCodes([$r->clinic_id]);
            }
        }

        return [];
    }

    /** @return list<string> */
    private function clinicCodes(array $clinicIds): array
    {
        return \App\Models\Clinic::query()->whereIn('id', $clinicIds)->where('status', 'active')->where('approval_status', 'APPROVED')
            ->whereNotNull('clinic_code')->orderBy('clinic_code')->pluck('clinic_code')->map(fn ($c) => (string) $c)->all();
    }

    private function issue(User $user, string $purpose): string
    {
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        DB::transaction(function () use ($user, $purpose, $raw) {
            // A newer request invalidates older unused links of the same kind.
            DB::table('account_recovery_tokens')->where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            AccountRecoveryToken::query()->create(['user_id' => $user->id, 'purpose' => $purpose, 'token_hash' => $this->hash($raw), 'expires_at' => now()->addMinutes($this->ttlMinutes())]);
        });

        return $raw;
    }

    private function url(string $raw): string
    {
        $url = route('recovery.show', ['token' => $raw]);
        if ((config('clinicconnect.recovery.force_https') ?? app()->isProduction()) && str_starts_with($url, 'http://')) {
            $url = 'https://'.substr($url, 7);
        }

        return $url;
    }

    private function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}
