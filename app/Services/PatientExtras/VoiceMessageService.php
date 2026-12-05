<?php

namespace App\Services\PatientExtras;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\PatientMessage;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Patient voice messages on the EXISTING patient_messages table (message_type = 'audio'), always tied to one of the patient's appointments.
 * Files live on the private `local` disk (never served publicly); every play/download goes through an authorised controller.
 * No speech-to-text: audio is stored and played back only.
 */
class VoiceMessageService
{
    /** detected MIME => safe extension (the stored name never uses the client's name or extension) */
    public const ALLOWED = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'application/ogg' => 'ogg', 'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/wave' => 'wav', 'audio/vnd.wave' => 'wav'];

    public function __construct(private readonly AuditLogger $audit, private readonly PatientExtrasNotifier $notify) {}

    public function store(User $patientUser, Appointment $appt, UploadedFile $file, int $durationSeconds): PatientMessage
    {
        $patient = $patientUser->patient;
        abort_unless($patientUser->is_active && $patient && (int) $appt->patient_id === (int) $patient->id, 403);
        if (in_array($appt->status, ['CANCELLED', 'REJECTED'], true)) {
            throw ValidationException::withMessages(['audio' => 'Voice messages cannot be added to a cancelled appointment.']);
        }
        $max = (int) config('clinicconnect.patient_extras.voice_max_bytes');
        if (! $file->isValid() || $file->getSize() === 0 || $file->getSize() > $max) {
            throw ValidationException::withMessages(['audio' => 'The recording is empty or larger than '.intdiv($max, 1048576).' MB.']);
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());   // sniffed from the BYTES, never the client header or extension
        if (! isset(self::ALLOWED[$mime])) {
            throw ValidationException::withMessages(['audio' => 'This audio format is not supported (webm, ogg, mp3, m4a or wav).']);
        }
        if ($durationSeconds < 1 || $durationSeconds > (int) config('clinicconnect.patient_extras.voice_max_seconds')) {
            throw ValidationException::withMessages(['audio' => 'The recording must be between 1 second and '.config('clinicconnect.patient_extras.voice_max_seconds').' seconds.']);
        }

        $path = 'voice/'.$patient->id.'/'.Str::uuid()->toString().'.'.self::ALLOWED[$mime];
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        $m = PatientMessage::query()->create([
            'appointment_id' => $appt->id, 'sender_role' => 'patient', 'sender_id' => $patient->id, 'message' => 'Voice message', 'message_type' => 'audio',
            'audio_path' => $path, 'audio_mime' => $mime, 'audio_size' => $file->getSize(), 'audio_duration_seconds' => $durationSeconds,
        ]);
        $this->audit->log($patientUser->id, $patientUser->role, 'VOICE_MESSAGE_UPLOADED', "message=#{$m->id} appointment=#{$appt->id} bytes={$m->audio_size}", $appt->clinic_id);
        $doc = Doctor::query()->find($appt->doctor_id);
        if ($doc) {
            $this->notify->to((int) $doc->user_id, (int) $appt->clinic_id, 'appointment', 'voice_message', 'New patient voice message', ['A patient attached a voice message to an appointment.'], 'normal', ['patient_message', $m->id]);
        }

        return $m;
    }

    /** Patient owner, or the doctor of that appointment while working in that appointment's clinic. Nobody else (not receptionists, not admins). */
    public function canAccess(User $u, PatientMessage $m): bool
    {
        if (! $u->is_active || $m->message_type !== 'audio' || $m->audio_path === null || $m->audio_deleted_at !== null) {
            return false;
        }
        $appt = $m->appointment;
        if (! $appt) {
            return false;
        }
        if ($u->role === User::ROLE_PATIENT) {
            return (int) $u->patient?->id === (int) $appt->patient_id;
        }
        if ($u->role === User::ROLE_DOCTOR) {
            return $u->doctor !== null && (int) $u->doctor->id === (int) $appt->doctor_id && (int) request()->session()->get('auth.clinic_id') === (int) $appt->clinic_id;
        }

        return false;
    }

    public function stream(User $u, PatientMessage $m): StreamedResponse
    {
        abort_unless($this->canAccess($u, $m) && Storage::disk('local')->exists($m->audio_path), 404);   // 404, not 403: do not reveal that it exists
        $this->audit->log($u->id, $u->role, 'VOICE_MESSAGE_PLAYED', "message=#{$m->id}", $m->appointment?->clinic_id);

        return Storage::disk('local')->response($m->audio_path, 'voice-message-'.$m->id.'.'.(self::ALLOWED[$m->audio_mime] ?? 'bin'), [
            'Content-Type' => $m->audio_mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'inline; filename="voice-message-'.$m->id.'"',
        ]);
    }

    /** Only the patient who sent it may delete it. The file is removed; the row is kept (marked deleted) so the conversation history stays consistent. */
    public function delete(User $patientUser, PatientMessage $m): void
    {
        $appt = $m->appointment;
        abort_unless($patientUser->role === User::ROLE_PATIENT && $appt && (int) $patientUser->patient?->id === (int) $appt->patient_id && $m->sender_role === 'patient' && $m->message_type === 'audio', 403);
        if ($m->audio_deleted_at === null) {
            $m->audio_path && Storage::disk('local')->delete($m->audio_path);
            $m->update(['audio_path' => null, 'audio_deleted_at' => now()]);
            $this->audit->log($patientUser->id, $patientUser->role, 'VOICE_MESSAGE_DELETED', "message=#{$m->id}", $appt->clinic_id);
        }
    }

    /** Retention: removes files older than the configured days. @return int */
    public function prune(): int
    {
        $n = 0;
        PatientMessage::query()->where('message_type', 'audio')->whereNull('audio_deleted_at')->whereNotNull('audio_path')
            ->where('created_at', '<', now()->subDays((int) config('clinicconnect.patient_extras.voice_retention_days')))->get()->each(function (PatientMessage $m) use (&$n) {
                Storage::disk('local')->delete($m->audio_path);
                $m->update(['audio_path' => null, 'audio_deleted_at' => now()]);
                $this->audit->log(null, 'system', 'VOICE_MESSAGE_RETENTION_DELETED', "message=#{$m->id}");
                $n++;
            });

        return $n;
    }
}
