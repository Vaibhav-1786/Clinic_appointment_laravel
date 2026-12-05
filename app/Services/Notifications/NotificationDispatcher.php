<?php

namespace App\Services\Notifications;

use App\Mail\AppointmentMail;
use App\Models\AppointmentReminder;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationDeliveryAttempt;
use App\Models\NotificationPreference;
use App\Models\NotificationUserSetting;
use App\Models\User;
use App\Services\Appointments\ClinicTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The ONE place a notification leaves the system (in-app row and/or e-mail). It
 *  - honours the per-category preference, the e-mail on/off switch, quiet hours (e-mail only) and the daily cap;
 *  - records a notification_deliveries row per channel and an attempt log, so nothing is "sent" without a trace;
 *  - never says "delivered": in-app = SENT once the row exists; e-mail = QUEUED when handed to the queue and SENT only when the mail
 *    transport accepted it (MessageSent event). A transport failure marks FAILED and schedules a retry (config reminders.*);
 *  - dedupes by (subject_type, subject_id, channel) when a subject is given, so a reminder is never delivered twice.
 * Only in-app + e-mail exist (no SMS/WhatsApp). Failures never throw into the caller.
 */
class NotificationDispatcher
{
    public const CHANNELS = ['in_app', 'email'];

    /**
     * @param array{user_id:int, clinic_id?:?int, category:string, type:string, title:string, lines:list<string>, priority?:string,
     *              related?:?array{0:string,1:int}, subject?:?array{0:string,1:int}, channels?:list<string>, cap?:bool, ignore_preferences?:bool} $s
     * @return array{in_app:string,email:string}  statuses: SENT | QUEUED | PENDING | SKIPPED | FAILED | DUPLICATE
     */
    public function deliver(array $s): array
    {
        $result = ['in_app' => 'SKIPPED', 'email' => 'SKIPPED'];
        $channels = $s['channels'] ?? self::CHANNELS;
        try {
            $user = User::query()->find($s['user_id']);
            if (! $user || ! $user->is_active) {
                return $result;
            }
            $settings = NotificationUserSetting::query()->where('user_id', $user->id)->first();
            $disabled = empty($s['ignore_preferences']) && NotificationPreference::query()->where('user_id', $user->id)->where('category', $s['category'])->where('enabled', 0)->exists();

            foreach (self::CHANNELS as $channel) {
                if (! in_array($channel, $channels, true)) {
                    continue;
                }
                $result[$channel] = $this->one($s, $user, $settings, $disabled, $channel);
            }
        } catch (Throwable $e) {
            Log::error('Notification dispatch failed', ['type' => $s['type'] ?? null, 'exception' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 160)]);
            foreach ($channels as $c) {
                if (($result[$c] ?? null) === 'SKIPPED') {
                    $result[$c] = 'FAILED';
                }
            }
        }

        return $result;
    }

    private function one(array $s, User $user, ?NotificationUserSetting $settings, bool $disabled, string $channel): string
    {
        $subject = $s['subject'] ?? null;
        $skip = null;
        if ($disabled) {
            $skip = 'Turned off in notification preferences';
        } elseif ($channel === 'email' && $settings && ! $settings->email_enabled) {
            $skip = 'E-mail notifications are switched off';
        } elseif ($channel === 'email' && ! $user->email) {
            $skip = 'No e-mail address';
        } elseif (! empty($s['cap']) && $this->overCap($user->id)) {
            $skip = 'Daily reminder limit reached';
        }

        $delivery = new NotificationDelivery;
        $delivery->forceFill([
            'user_id' => $user->id, 'clinic_id' => $s['clinic_id'] ?? null,
            'subject_type' => $subject[0] ?? null, 'subject_id' => $subject[1] ?? null,
            'channel' => $channel, 'category' => $s['category'], 'type' => $s['type'],
            'title' => mb_substr($s['title'], 0, 150), 'body' => implode("\n", $s['lines']),
            'status' => $skip ? 'SKIPPED' : 'PENDING', 'skip_reason' => $skip,
            'max_attempts' => (int) config('clinicconnect.reminders.max_attempts', 3),
        ]);
        try {
            $delivery->save();
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                return 'DUPLICATE';                       // someone else already delivered / is delivering this subject
            }
            throw $e;
        }
        if ($skip) {
            $this->log($delivery, 'SKIPPED', $skip);
            $this->after($delivery);

            return 'SKIPPED';
        }

        if ($channel === 'in_app') {
            $n = new Notification;
            $n->forceFill([
                'user_id' => $user->id, 'clinic_id' => $s['clinic_id'] ?? null, 'type' => $s['type'], 'category' => $s['category'],
                'priority' => in_array($s['priority'] ?? 'normal', Notification::PRIORITIES, true) ? ($s['priority'] ?? 'normal') : 'normal',
                'title' => mb_substr($s['title'], 0, 150), 'message' => implode("\n", $s['lines']),
                'related_type' => $s['related'][0] ?? null, 'related_id' => $s['related'][1] ?? null,
            ])->save();
            $delivery->forceFill(['status' => 'SENT', 'attempts' => 1, 'sent_at' => now(), 'notification_id' => $n->id])->save();
            $this->log($delivery, 'SENT');
            $this->after($delivery);

            return 'SENT';
        }

        // e-mail: quiet hours hold it back; otherwise hand it to the mail queue now.
        if ($settings && QuietHours::isQuiet($settings->quiet_start, $settings->quiet_end)) {
            $delivery->forceFill(['next_attempt_at' => QuietHours::endsAt($settings->quiet_end)->utc()->toDateTimeString()])->save();
            $this->after($delivery);

            return 'PENDING';
        }
        $this->queueEmail($delivery->forceFill(['attempts' => 1]), $user);

        return $delivery->refresh()->status;
    }

    /** Hand one e-mail to the queue. QUEUED here means "accepted by the queue", nothing more. */
    private function queueEmail(NotificationDelivery $delivery, User $user): void
    {
        $delivery->forceFill(['status' => 'QUEUED', 'queued_at' => now(), 'next_attempt_at' => null])->save();
        $this->log($delivery, 'QUEUED');
        try {
            Mail::to($user->email)->queue((new AppointmentMail($delivery->title, explode("\n", $delivery->body)))->forDelivery($delivery->id));
        } catch (Throwable $e) {
            $this->markFailed($delivery->id, $e);

            return;
        }
        $this->after($delivery->refresh());
    }

    /** Called by the scheduler: sends deferred (quiet-hours) and failed e-mails whose retry time has come. Idempotent and safe to run in parallel. */
    public function processDue(int $limit = 200): int
    {
        $n = 0;
        NotificationDelivery::query()->where('channel', 'email')->whereIn('status', ['PENDING', 'FAILED'])
            ->whereNotNull('next_attempt_at')->where('next_attempt_at', '<=', now())->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('id')->limit($limit)->pluck('id')->each(function ($id) use (&$n) {
                $claimed = NotificationDelivery::query()->whereKey($id)->whereIn('status', ['PENDING', 'FAILED'])->whereNotNull('next_attempt_at')
                    ->where('next_attempt_at', '<=', now())->whereColumn('attempts', '<', 'max_attempts')
                    ->update(['status' => 'QUEUED', 'attempts' => DB::raw('attempts + 1'), 'queued_at' => now(), 'next_attempt_at' => null, 'updated_at' => now()]);
                if ($claimed !== 1) {
                    return;
                }
                $d = NotificationDelivery::query()->find($id);
                $user = User::query()->find($d->user_id);
                if (! $user || ! $user->is_active || ! $user->email) {
                    $d->forceFill(['status' => 'SKIPPED', 'skip_reason' => 'Recipient inactive or without e-mail'])->save();
                    $this->log($d, 'SKIPPED', $d->skip_reason);
                    $this->after($d);

                    return;
                }
                $this->log($d, 'QUEUED');
                try {
                    Mail::to($user->email)->queue((new AppointmentMail($d->title, explode("\n", $d->body)))->forDelivery($d->id));
                } catch (Throwable $e) {
                    $this->markFailed($d->id, $e);

                    return;
                }
                $n++;
            });

        return $n;
    }

    /** Mail transport accepted the message (MessageSent). Not proof of inbox delivery. */
    public function markSent(int $deliveryId): void
    {
        $d = NotificationDelivery::query()->find($deliveryId);
        if (! $d || in_array($d->status, ['SENT', 'CANCELLED'], true)) {
            return;
        }
        $d->forceFill(['status' => 'SENT', 'sent_at' => now(), 'last_error' => null, 'next_attempt_at' => null])->save();
        $this->log($d, 'SENT');
        $this->after($d);
    }

    public function markFailed(int $deliveryId, Throwable $e): void
    {
        $d = NotificationDelivery::query()->find($deliveryId);
        if (! $d || $d->status === 'SENT' || $d->status === 'CANCELLED') {
            return;
        }
        $error = mb_substr(class_basename($e).': '.preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[address]', $e->getMessage()), 0, 250);
        $final = $d->attempts >= $d->max_attempts;
        $backoff = (array) config('clinicconnect.reminders.retry_backoff_minutes', [5, 30, 120]);
        $wait = (int) ($backoff[min($d->attempts - 1, count($backoff) - 1)] ?? 30);
        $d->forceFill([
            'status' => 'FAILED', 'last_error' => $error, 'failed_at' => now(),
            'next_attempt_at' => $final ? null : now()->addMinutes(max(1, $wait)),
        ])->save();
        $this->log($d, 'FAILED', $error);
        $this->after($d);
        if ($final) {
            try {
                app(StaffNotifier::class)->deliveryFailed($d);
            } catch (Throwable) {
            }
        }
    }

    /** Manual retry (receptionist/admin): gives failed e-mails of a subject set one more round. */
    public function retryFailed(string $subjectType, array $subjectIds): int
    {
        return NotificationDelivery::query()->where('subject_type', $subjectType)->whereIn('subject_id', $subjectIds)->where('status', 'FAILED')
            ->update(['attempts' => 0, 'next_attempt_at' => now(), 'updated_at' => now()]);
    }

    private function overCap(int $userId): bool
    {
        $cap = (int) config('clinicconnect.reminders.max_per_user_per_day', 4);
        $dayStart = ClinicTime::today()->utc();
        $count = NotificationDelivery::query()->where('user_id', $userId)->where('channel', 'in_app')->whereIn('type', ['appointment_reminder', 'appointment_escalation'])
            ->where('created_at', '>=', $dayStart)->count();

        return $count >= $cap;
    }

    private function log(NotificationDelivery $d, string $outcome, ?string $error = null): void
    {
        $a = new NotificationDeliveryAttempt;
        $a->forceFill(['delivery_id' => $d->id, 'attempt_no' => max(1, (int) $d->attempts), 'outcome' => $outcome, 'error' => $error ? mb_substr($error, 0, 250) : null, 'attempted_at' => now()])->save();
    }

    /** Keep the owning reminder in step with its deliveries. */
    private function after(NotificationDelivery $d): void
    {
        if ($d->subject_type === 'reminder') {
            app(\App\Services\Reminders\ReminderService::class)->refreshStatus((int) $d->subject_id);
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        return in_array((int) ($e->errorInfo[1] ?? 0), [1062], true);
    }

    /** Combined status of all deliveries of one subject: SENT > QUEUED/PENDING > FAILED > SKIPPED. */
    public static function combine(iterable $statuses): string
    {
        $set = collect($statuses)->unique()->all();
        foreach (['SENT', 'QUEUED', 'PENDING', 'FAILED'] as $s) {
            if (in_array($s, $set, true)) {
                return $s === 'PENDING' ? 'QUEUED' : $s;
            }
        }

        return 'SKIPPED';
    }
}
