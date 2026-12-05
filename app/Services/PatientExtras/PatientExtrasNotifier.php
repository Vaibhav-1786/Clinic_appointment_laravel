<?php

namespace App\Services\PatientExtras;

use App\Services\Notifications\NotificationDispatcher;
use App\Services\Notifications\StaffNotifier;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Milestone 10 notifications. A thin wrapper over the Milestone 8 NotificationDispatcher (no parallel system); failures never reach the caller. */
class PatientExtrasNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher, private readonly StaffNotifier $staff) {}

    /**
     * @param list<string> $lines
     * @param array{0:string,1:int}|null $subject only for SINGLE-recipient notifications (the dispatcher dedupes per subject, not per user)
     * @return array{in_app:string,email:string}
     */
    public function to(int $userId, ?int $clinicId, string $category, string $type, string $title, array $lines, string $priority = 'normal',
        ?array $related = null, ?array $subject = null, array $channels = ['in_app', 'email'], bool $ignorePreferences = false): array
    {
        try {
            return $this->dispatcher->deliver([
                'user_id' => $userId, 'clinic_id' => $clinicId, 'category' => $category, 'type' => $type, 'title' => $title, 'lines' => $lines,
                'priority' => $priority, 'related' => $related, 'subject' => $subject, 'channels' => $channels, 'ignore_preferences' => $ignorePreferences,
            ]);
        } catch (Throwable $e) {
            Log::error('Milestone 10 notification failed', ['type' => $type, 'exception' => $e::class]);

            return ['in_app' => 'FAILED', 'email' => 'SKIPPED'];
        }
    }

    /**
     * @return list<int> user ids of the active people who staff the clinic's front desk: its receptionists, or - when the clinic is
     *                   configured as "no receptionist" - its active doctors (same rule as StaffNotifier / FrontDesk).
     */
    public function frontDesk(int $clinicId): array
    {
        return $this->staff->receptionists($clinicId, null);
    }
}
