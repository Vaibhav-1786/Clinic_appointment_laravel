<?php

namespace App\Services\Onboarding;

use App\Models\User;
use App\Notifications\DoctorApprovedNotification;
use App\Notifications\ReceptionistWelcomeNotification;
use App\Services\AuditLogger;
use ArrayObject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Sends the onboarding e-mails strictly AFTER the outermost database transaction has committed.
 *
 * DB::afterCommit() runs the callback immediately when no transaction is open, and otherwise when the OUTERMOST
 * transaction commits - so ApplicationReviewService::approve() (itself nested inside DoctorOnboardingService::onboard())
 * never mails early, and a rollback anywhere discards the callback so no e-mail is sent.
 *
 * An e-mail failure is caught here: it is logged (exception class + ids only, never a token, link or address)
 * and audited, but never undoes the committed database work. The returned ArrayObject['status'] becomes
 * 'sent' | 'failed' once the callback has run, so a controller can tell the actor what happened.
 */
class OnboardingMailer
{
    public function __construct(private readonly AccountSetupLinkService $links, private readonly AuditLogger $audit) {}

    /** @return ArrayObject<string,string> */
    public function doctorApproved(int $userId, int $actingAdminId, string $fullName, string $doctorCode, string $clinicCode, string $clinicName, bool $newAccount): ArrayObject
    {
        return $this->afterCommit('DOCTOR_APPROVAL_EMAIL', $actingAdminId, 'admin', $userId, function (User $user) use ($fullName, $doctorCode, $clinicCode, $clinicName, $newAccount) {
            // Existing accounts keep their password: no setup link (and therefore no token) is created for them.
            $url = $newAccount ? $this->links->urlFor($user) : null;
            Notification::route('mail', $user->email)->notify(
                new DoctorApprovedNotification($fullName, $doctorCode, $clinicCode, $clinicName, $url, $this->links->expiryHours())
            );
        });
    }

    /** @return ArrayObject<string,string> */
    public function receptionistWelcome(int $userId, int $actingDoctorUserId, string $fullName, string $receptionistCode, string $clinicCode, string $clinicName): ArrayObject
    {
        return $this->afterCommit('RECEPTIONIST_WELCOME_EMAIL', $actingDoctorUserId, 'doctor', $userId, function (User $user) use ($fullName, $receptionistCode, $clinicCode, $clinicName) {
            Notification::route('mail', $user->email)->notify(
                new ReceptionistWelcomeNotification($fullName, $receptionistCode, $clinicCode, $clinicName, $this->links->urlFor($user), $this->links->expiryHours())
            );
        });
    }

    /** @param callable(User):void $send */
    private function afterCommit(string $action, int $actorId, string $actorRole, int $userId, callable $send): ArrayObject
    {
        $outcome = new ArrayObject(['status' => 'pending']);

        DB::afterCommit(function () use ($action, $actorId, $actorRole, $userId, $send, $outcome) {
            try {
                $user = User::query()->find($userId);
                if (! $user) {
                    throw new \RuntimeException('Onboarding user vanished before e-mail dispatch.');
                }
                $send($user);
                $outcome['status'] = 'sent';
                $this->audit->log($actorId, $actorRole, $action.'_SENT', "user #{$userId}");
            } catch (Throwable $e) {
                $outcome['status'] = 'failed';
                // No message text: mail-transport errors can echo the recipient, link or credentials.
                Log::error('Onboarding e-mail failed', ['action' => $action, 'user_id' => $userId, 'exception' => $e::class]);
                $this->audit->log($actorId, $actorRole, $action.'_FAILED', "user #{$userId}");
            }
        });

        return $outcome;
    }
}
