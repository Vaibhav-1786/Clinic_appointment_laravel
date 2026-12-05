<?php

namespace App\Services\Notifications;

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\NotificationPreference;
use App\Models\NotificationUserSetting;
use App\Models\OpdQueueEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Everything the notification centre needs. OWNERSHIP IS ENFORCED HERE: every query starts from the signed-in user's own rows,
 * so another account's notification simply does not exist for them (404, not 403 - no confirmation that it exists).
 * Staff additionally see only notifications of the clinic they logged in to (or ones without a clinic); admins and patients are not clinic-bound.
 */
class NotificationCentreService
{
    /** category => label shown in the filters and in preferences */
    public const CATEGORIES = [
        'appointment' => 'Appointments', 'reminder' => 'Reminders', 'queue' => 'Queue', 'payment' => 'Billing', 'follow_up' => 'Follow-ups',
        'prescription' => 'Prescriptions', 'emergency' => 'Emergency', 'system' => 'System',
    ];

    public function query(User $user, ?int $clinicId): Builder
    {
        return Notification::query()->where('user_id', $user->id)
            ->when(in_array($user->role, [User::ROLE_DOCTOR, User::ROLE_RECEPTIONIST], true) && $clinicId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('clinic_id')->orWhere('clinic_id', $clinicId)));
    }

    public function find(User $user, ?int $clinicId, int $id): Notification
    {
        return $this->query($user, $clinicId)->whereKey($id)->firstOrFail();
    }

    public function unreadCount(User $user, ?int $clinicId): int
    {
        return $this->query($user, $clinicId)->where('archived', 0)->where('is_read', 0)->count();
    }

    /** @param array{state?:?string,category?:?string,priority?:?string,q?:?string} $f */
    public function filtered(User $user, ?int $clinicId, array $f): Builder
    {
        $state = $f['state'] ?? 'active';
        $q = $this->query($user, $clinicId)
            ->when($state === 'archived', fn ($x) => $x->where('archived', 1), fn ($x) => $x->where('archived', 0))
            ->when($state === 'unread', fn ($x) => $x->where('is_read', 0))
            ->when($state === 'read', fn ($x) => $x->where('is_read', 1))
            ->when(! empty($f['category']), fn ($x) => $x->where('category', $f['category']))
            ->when(! empty($f['priority']), fn ($x) => $x->where('priority', $f['priority']));
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($f['q'])).'%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('message', 'like', $like));
        }

        return $q->orderByDesc('id');
    }

    public function markRead(Notification $n, bool $read): void
    {
        $n->forceFill(['is_read' => $read, 'read_at' => $read ? ($n->read_at ?? now()) : null])->save();
    }

    public function markAllRead(User $user, ?int $clinicId): int
    {
        return $this->query($user, $clinicId)->where('archived', 0)->where('is_read', 0)->update(['is_read' => 1, 'read_at' => now()]);
    }

    public function archive(Notification $n): void
    {
        $n->forceFill(['archived' => true, 'is_read' => true, 'read_at' => $n->read_at ?? now()])->save();
    }

    /**
     * Where the notification leads, ONLY if the viewer is allowed to open it (the related record's own policy decides). Otherwise null:
     * a notification can never be used to reach a record the user could not open directly.
     */
    public function linkFor(Notification $n, User $user): ?string
    {
        if (! $n->related_type || ! $n->related_id) {
            return null;
        }
        $id = (int) $n->related_id;
        $gate = Gate::forUser($user);
        switch ($n->related_type) {
            case 'appointment':
                $a = Appointment::query()->find($id);

                return $a && $gate->allows('view', $a) ? route('appointments.show', $a) : null;
            case 'opd_queue':
                $e = OpdQueueEntry::query()->find($id);
                if (! $e || ! $gate->allows('view', $e)) {
                    return null;
                }

                return match ($user->role) {
                    User::ROLE_RECEPTIONIST => route('receptionist.opd.show', $e),
                    User::ROLE_DOCTOR => route('doctor.queue'),
                    default => route('patient.queue'),
                };
            case 'reminder':
                $r = \App\Models\AppointmentReminder::query()->find($id);

                return $r && $gate->allows('view', $r) ? route($user->role === User::ROLE_DOCTOR ? 'doctor.reminders.index' : 'receptionist.reminders.index') : null;
            case 'sos_alert':
                $x = \App\Models\SosAlert::query()->find($id);
                if (! $x) {
                    return null;
                }
                if ($user->role === User::ROLE_PATIENT) {
                    return (int) $user->patient?->id === (int) $x->patient_id ? route('patient.sos.index') : null;
                }
                if (! app(\App\Services\PatientExtras\SosService::class)->staffMay($user, $x)) {
                    return null;
                }

                return route($user->role === User::ROLE_DOCTOR ? 'doctor.desk.sos.index' : 'receptionist.sos.index');
            case 'invoice':
                $i = \App\Models\Invoice::query()->find($id);

                return $i && $gate->allows('view', $i) ? route('invoices.show', $i) : null;
        }

        return null;
    }

    // ---- preferences ---------------------------------------------------------------------------------------------

    /** @return array{categories:array<string,bool>,email_enabled:bool,quiet_start:?string,quiet_end:?string,reminder_lead_hours:?int} */
    public function preferences(User $user): array
    {
        $off = NotificationPreference::query()->where('user_id', $user->id)->where('enabled', 0)->pluck('category')->all();
        $s = NotificationUserSetting::query()->where('user_id', $user->id)->first();

        return [
            'categories' => collect(self::CATEGORIES)->map(fn ($label, $key) => ! in_array($key, $off, true))->all(),
            'email_enabled' => $s ? (bool) $s->email_enabled : true,
            'quiet_start' => $s?->quiet_start ? substr((string) $s->quiet_start, 0, 5) : null,
            'quiet_end' => $s?->quiet_end ? substr((string) $s->quiet_end, 0, 5) : null,
            'reminder_lead_hours' => $s?->reminder_lead_hours,
        ];
    }

    public function savePreferences(User $user, array $enabledCategories, bool $emailEnabled, ?string $quietStart, ?string $quietEnd, ?int $lead): void
    {
        foreach (array_keys(self::CATEGORIES) as $cat) {
            NotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'category' => $cat], ['enabled' => in_array($cat, $enabledCategories, true) ? 1 : 0]);
        }
        $s = NotificationUserSetting::query()->where('user_id', $user->id)->first() ?? new NotificationUserSetting;
        $s->forceFill(['user_id' => $user->id, 'email_enabled' => $emailEnabled, 'quiet_start' => $quietStart ?: null, 'quiet_end' => $quietEnd ?: null, 'reminder_lead_hours' => $lead ?: null, 'updated_at' => now()])->save();
    }
}
