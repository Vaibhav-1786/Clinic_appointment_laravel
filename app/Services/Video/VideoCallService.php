<?php

namespace App\Services\Video;

use App\Models\Appointment;
use App\Models\User;
use App\Models\VideoSession;
use App\Models\VideoSignal;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Milestone 11 video consultation rules. EVERY endpoint goes through participant()/guard(): there is no path that trusts the browser.
 * Only the patient on the appointment and the appointment's doctor (in their session clinic) can take part; receptionists and admins cannot.
 * The server only relays opaque WebRTC setup messages; media never touches it and nothing is recorded.
 */
class VideoCallService
{
    public const OPEN_STATUSES = ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION'];
    public const TYPES = ['offer', 'answer', 'ice-candidate', 'leave'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return 'patient'|'doctor' */
    public function participant(User $user, Appointment $a): string
    {
        if (! $user->is_active) {
            throw new VideoCallException('forbidden', 403);
        }
        if ($user->role === User::ROLE_PATIENT && $user->patient && (int) $a->patient_id === (int) $user->patient->id) {
            return 'patient';
        }
        if ($user->role === User::ROLE_DOCTOR && $user->doctor && (int) $a->doctor_id === (int) $user->doctor->id
            && (int) session('auth.clinic_id') === (int) $a->clinic_id) {
            return 'doctor';
        }
        throw new VideoCallException('forbidden', 403);
    }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} join window opens / closes */
    public function window(Appointment $a): array
    {
        $tz = config('app.timezone');
        $date = CarbonImmutable::parse($a->appointment_date->toDateString(), $tz);
        $start = $date->setTimeFromTimeString((string) $a->appointment_time);
        $end = $a->end_time ? $date->setTimeFromTimeString((string) $a->end_time) : $start->addMinutes((int) config('clinicconnect.video.default_slot_minutes', 30));
        if ($end->lessThanOrEqualTo($start)) {
            $end = $start->addMinutes((int) config('clinicconnect.video.default_slot_minutes', 30));
        }

        return [$start->subMinutes((int) config('clinicconnect.video.join_early_minutes', 15)), $end->addMinutes((int) config('clinicconnect.video.join_late_minutes', 60))];
    }

    /** Checks everything that must hold to join or keep signalling. Returns the role. */
    public function guard(User $user, Appointment $a, bool $needLiveSession = false): string
    {
        $role = $this->participant($user, $a);
        if ($a->consultation_mode !== 'ONLINE') {
            throw new VideoCallException('not_online', 409);
        }
        $session = VideoSession::query()->where('appointment_id', $a->id)->first();
        if ($session && $session->status === 'ENDED') {
            throw new VideoCallException('ended', 410);
        }
        if (! in_array($a->status, self::OPEN_STATUSES, true)) {
            throw new VideoCallException('appointment_not_open', 409);
        }
        [$opens, $closes] = $this->window($a);
        $now = CarbonImmutable::now();
        if ($now->lessThan($opens)) {
            throw new VideoCallException('too_early', 423, ['opens_at' => $opens->toIso8601String()]);
        }
        if ($now->greaterThan($closes)) {
            throw new VideoCallException('too_late', 410, ['closed_at' => $closes->toIso8601String()]);
        }
        if ($needLiveSession && ! $session) {
            throw new VideoCallException('not_joined', 409);
        }

        return $role;
    }

    public function join(User $user, Appointment $a): array
    {
        $role = $this->guard($user, $a);
        $session = DB::transaction(function () use ($a, $role) {
            $s = VideoSession::query()->where('appointment_id', $a->id)->lockForUpdate()->first();
            if (! $s) {
                try {
                    $s = VideoSession::query()->create(['appointment_id' => $a->id, 'patient_id' => $a->patient_id, 'doctor_id' => $a->doctor_id, 'clinic_id' => $a->clinic_id, 'status' => 'SCHEDULED']);
                } catch (\Illuminate\Database\QueryException) {
                    $s = VideoSession::query()->where('appointment_id', $a->id)->lockForUpdate()->firstOrFail();   // unique(appointment_id) lost a race
                }
            }
            if ($s->status === 'ENDED') {
                throw new VideoCallException('ended', 410);
            }
            $s->forceFill([$role.'_joined_at' => now(), $role.'_left_at' => null]);
            if ($s->patient_joined_at && $s->doctor_joined_at && ! $s->patient_left_at && ! $s->doctor_left_at) {
                $s->status = 'ACTIVE';
                $s->started_at ??= now();
            }
            $s->save();

            return $s;
        });
        $this->audit->log($user->id, $user->role, 'VIDEO_JOINED', "Video consultation joined (appointment #{$a->id})", $a->clinic_id);

        return ['role' => $role, 'session' => $session, 'cursor' => (int) VideoSignal::query()->where('session_id', $session->id)->max('id')];
    }

    public function status(User $user, Appointment $a): array
    {
        $role = $this->participant($user, $a);
        [$opens, $closes] = $this->window($a);
        $s = VideoSession::query()->where('appointment_id', $a->id)->first();
        $state = 'ready';
        $detail = [];
        try {
            $this->guard($user, $a);
        } catch (VideoCallException $e) {
            $state = $e->codeName;
            $detail = $e->extra;
        }
        $other = $role === 'doctor' ? 'patient' : 'doctor';

        return ['role' => $role, 'state' => $state, 'opens_at' => $opens->toIso8601String(), 'closes_at' => $closes->toIso8601String(),
            'peer_present' => (bool) ($s && $s->{$other.'_joined_at'} && ! $s->{$other.'_left_at'} && $s->status !== 'ENDED'),
            'ended' => (bool) ($s && $s->status === 'ENDED'), 'end_reason' => $s?->end_reason] + $detail;
    }

    public function signal(User $user, Appointment $a, string $type, string $payload): VideoSignal
    {
        $role = $this->guard($user, $a, true);
        $this->validatePayload($type, $payload);
        $s = VideoSession::query()->where('appointment_id', $a->id)->firstOrFail();
        if (! $s->{$role.'_joined_at'} || $s->{$role.'_left_at'}) {
            throw new VideoCallException('not_joined', 409);
        }

        return VideoSignal::query()->create(['session_id' => $s->id, 'sender_role' => $role, 'signal_type' => $type, 'payload' => $payload]);
    }

    /** Signals sent by the OTHER participant after `$after`, oldest first. */
    public function poll(User $user, Appointment $a, int $after): array
    {
        $role = $this->guard($user, $a, true);
        $s = VideoSession::query()->where('appointment_id', $a->id)->firstOrFail();

        return VideoSignal::query()->where('session_id', $s->id)->where('id', '>', max(0, $after))->where('sender_role', '<>', $role)
            ->orderBy('id')->limit(100)->get(['id', 'signal_type', 'payload'])->map(fn ($r) => ['id' => $r->id, 'type' => $r->signal_type, 'payload' => $r->payload])->all();
    }

    public function leave(User $user, Appointment $a): void
    {
        $role = $this->participant($user, $a);
        DB::transaction(function () use ($a, $role) {
            $s = VideoSession::query()->where('appointment_id', $a->id)->lockForUpdate()->first();
            if ($s && $s->status !== 'ENDED') {
                $s->forceFill([$role.'_left_at' => now()])->save();
                VideoSignal::query()->create(['session_id' => $s->id, 'sender_role' => $role, 'signal_type' => 'leave', 'payload' => '{}']);
            }
        });
        $this->audit->log($user->id, $user->role, 'VIDEO_LEFT', "Video consultation left (appointment #{$a->id})", $a->clinic_id);
    }

    /** Only the doctor can end the call for everyone. Signals (SDP / ICE addresses) are deleted at once. */
    public function end(User $user, Appointment $a): void
    {
        $role = $this->participant($user, $a);
        if ($role !== 'doctor') {
            throw new VideoCallException('forbidden', 403);
        }
        DB::transaction(function () use ($a) {
            $s = VideoSession::query()->where('appointment_id', $a->id)->lockForUpdate()->first();
            if (! $s) {
                throw new VideoCallException('not_joined', 409);
            }
            if ($s->status !== 'ENDED') {
                VideoSignal::query()->where('session_id', $s->id)->delete();   // SDP / ICE contain network addresses: drop them at once
                $s->forceFill(['status' => 'ENDED', 'ended_at' => now(), 'end_reason' => 'doctor_ended', 'ended_by_role' => 'doctor', 'doctor_left_at' => $s->doctor_left_at ?? now()])->save();
                VideoSignal::query()->create(['session_id' => $s->id, 'sender_role' => 'doctor', 'signal_type' => 'leave', 'payload' => '{}']);
            }
        });
        $this->audit->log($user->id, $user->role, 'VIDEO_ENDED', "Video consultation ended by the doctor (appointment #{$a->id})", $a->clinic_id);
    }

    /** ICE servers; TURN credentials are short-lived HMACs (coturn use-auth-secret), never the shared secret. */
    public function iceServers(User $user): array
    {
        $cfg = config('clinicconnect.video');
        $servers = [];
        if ($cfg['stun_urls']) {
            $servers[] = ['urls' => $cfg['stun_urls']];
        }
        if ($cfg['turn_urls'] && (string) $cfg['turn_secret'] !== '') {
            $username = (time() + (int) $cfg['turn_ttl_seconds']).':u'.$user->id;
            $servers[] = ['urls' => $cfg['turn_urls'], 'username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, (string) $cfg['turn_secret'], true))];
        }

        return $servers;
    }

    private function validatePayload(string $type, string $payload): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new VideoCallException('bad_signal', 422);
        }
        if (strlen($payload) > (int) config('clinicconnect.video.max_signal_bytes', 16384)) {
            throw new VideoCallException('bad_signal', 422);
        }
        $d = json_decode($payload, true);
        $ok = is_array($d) && match ($type) {
            'offer' => ($d['type'] ?? null) === 'offer' && is_string($d['sdp'] ?? null),
            'answer' => ($d['type'] ?? null) === 'answer' && is_string($d['sdp'] ?? null),
            'ice-candidate' => is_string($d['candidate'] ?? null),
            'leave' => true,
        };
        if (! $ok) {
            throw new VideoCallException('bad_signal', 422);
        }
    }

    public function prune(): int
    {
        $cut = now()->subHours(max(1, (int) config('clinicconnect.video.retention_hours', 24)));
        $n = VideoSignal::query()->where('created_at', '<', $cut)->delete();
        // Sessions whose window has long closed but were never ended are closed, not deleted (kept as history).
        $n += VideoSession::query()->where('status', '<>', 'ENDED')->where('created_at', '<', $cut)->update(['status' => 'ENDED', 'ended_at' => now(), 'end_reason' => 'expired']);

        return $n;
    }
}
