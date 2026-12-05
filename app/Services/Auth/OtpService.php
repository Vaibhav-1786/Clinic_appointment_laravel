<?php

namespace App\Services\Auth;

use App\Exceptions\LoginException;
use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use App\Models\TwoFactorSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Optional two-factor login (e-mail one-time code). Rules preserved from the original two_factor.py:
 * 6-digit code, 5 minute lifetime, max 5 wrong attempts, code stored hashed, single use.
 * Changed on purpose: the code is NEVER returned in a response or stored in a notification;
 * the pending token is stored hashed (the raw token only lives in the user's session).
 */
class OtpService
{
    public const TTL_MINUTES = 5;
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly PasswordService $passwords) {}

    public function isEnabled(int $userId): bool
    {
        return (bool) TwoFactorSetting::query()->where('user_id', $userId)->value('enabled');
    }

    /** @return string raw pending token (keep in the session only) */
    public function start(User $user, string $role, array $claims): string
    {
        $raw = Str::random(48);
        $code = $this->newCode();

        $row = OtpCode::create([
            'user_id' => $user->id,
            'role' => $role,
            'pending_token' => hash('sha256', $raw),
            'otp_hash' => $this->passwords->make($code),
            'extra_claims' => $claims,
            'response_payload' => [],
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        $this->send($user, $code, $row);

        return $raw;
    }

    /** @return array{user: User, role: string, claims: array} */
    public function verify(string $rawToken, string $code): array
    {
        $row = $this->find($rawToken);
        if (! $row) {
            throw new LoginException(__('auth.msg_session_expired'), 400);
        }
        if ($row->expires_at->isPast()) {
            throw new LoginException('This code has expired. Please log in again.', 400);
        }
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            throw new LoginException('Too many incorrect attempts. Please log in again.', 429);
        }
        if (! $this->passwords->verify(trim($code), $row->otp_hash)) {
            $row->increment('attempts');
            $remaining = max(self::MAX_ATTEMPTS - $row->attempts, 0);
            throw new LoginException("Incorrect code. {$remaining} attempt(s) remaining.", 401);
        }

        // Single use: only one concurrent request can flip consumed_at from NULL.
        $claimed = OtpCode::query()->whereKey($row->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        if ($claimed !== 1) {
            throw new LoginException(__('auth.msg_session_expired'), 400);
        }

        $user = User::query()->find($row->user_id);
        if (! $user || ! $user->is_active) {
            throw new LoginException(__('auth.msg_account_disabled'), 403);
        }

        return ['user' => $user, 'role' => $row->role, 'claims' => $row->extra_claims ?? []];
    }

    public function resend(string $rawToken): void
    {
        $row = $this->find($rawToken);
        if (! $row) {
            throw new LoginException(__('auth.msg_session_expired'), 400);
        }
        $code = $this->newCode();
        $row->forceFill([
            'otp_hash' => $this->passwords->make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
        ])->save();

        $this->send($row->user, $code, $row);
    }

    private function find(string $rawToken): ?OtpCode
    {
        return OtpCode::query()
            ->where('pending_token', hash('sha256', $rawToken))
            ->whereNull('consumed_at')
            ->first();
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function send(User $user, string $code, OtpCode $row): void
    {
        try {
            Mail::to($user->email)->locale(in_array($user->preferred_language, \App\Http\Middleware\SetLocale::supported(), true) ? $user->preferred_language : app()->getLocale())->send(new OtpCodeMail($code, self::TTL_MINUTES));
        } catch (Throwable $e) {
            Log::error('Could not send login OTP e-mail', ['user_id' => $user->id, 'exception' => $e::class]);
            $row->delete();
            throw new LoginException('We could not send your verification code. Please try again later.', 503);
        }
    }
}
