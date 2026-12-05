<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\PatientVisibleNote;
use App\Models\PatientVisibleNoteEvent;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Patient-visible notes. The doctor WRITES this text separately (nothing is copied from the internal note) and must explicitly approve it.
 *  draft -> published (approval) ; published -> (edit working copy, patient still sees the LAST APPROVED text) -> republish ;
 *  published -> withdrawn (patient sees nothing) ; withdrawn -> published again only through a new approval.
 */
class PatientVisibleNoteService
{
    public const WRITABLE = ['CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function saveDraft(Appointment $appointment, Doctor $doctor, User $actor, string $title, string $body): PatientVisibleNote
    {
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || $body === '') {
            throw new ClinicalException('Enter both a title and the note text.');
        }

        return DB::transaction(function () use ($appointment, $doctor, $actor, $title, $body) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ((int) $appt->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
            }
            if (! in_array($appt->status, self::WRITABLE, true)) {
                throw new ClinicalException('A patient-visible note can only be written once the patient is checked in.');
            }
            $note = PatientVisibleNote::query()->where('appointment_id', $appt->id)->where('doctor_id', $doctor->id)->lockForUpdate()->first();
            $isNew = $note === null;
            $note ??= new PatientVisibleNote;
            $note->fill(['title' => mb_substr($title, 0, 150), 'body' => mb_substr($body, 0, 5000)]);
            if ($isNew) {
                $note->forceFill(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $appt->patient_id,
                    'family_member_id' => $appt->family_member_id, 'clinic_id' => $appt->clinic_id, 'status' => PatientVisibleNote::DRAFT]);
            } elseif (! $note->isDirty()) {
                return $note;                                    // nothing changed: no history entry
            }
            $note->save();
            $this->event($note, $isNew ? 'created' : 'edited', $actor);
            $this->audit->log($actor->id, $actor->role, 'PATIENT_NOTE_'.($isNew ? 'CREATED' : 'EDITED'), "note_id={$note->id} appointment_id={$appt->id}", $appt->clinic_id);

            return $note;
        });
    }

    public function publish(PatientVisibleNote $note, Doctor $doctor, User $actor, bool $approved): PatientVisibleNote
    {
        if (! $approved) {
            throw new ClinicalException('Tick the approval box to confirm you have reviewed this text for the patient.');
        }

        return DB::transaction(function () use ($note, $doctor, $actor) {
            $n = $this->lockedOwned($note, $doctor);
            if ($n->status === PatientVisibleNote::PUBLISHED && ! $n->hasUnpublishedChanges()) {
                throw new ClinicalException('This note is already published with the same text.', ClinicalException::CONFLICT);
            }
            $republish = $n->published_version > 0;
            $n->forceFill(['status' => PatientVisibleNote::PUBLISHED, 'published_title' => $n->title, 'published_body' => $n->body,
                'published_version' => $n->published_version + 1, 'published_at' => now(), 'published_by_user_id' => $actor->id,
                'withdrawn_at' => null, 'withdrawn_reason' => null])->save();
            $this->event($n, $republish ? 'republished' : 'published', $actor, null, hash('sha256', $n->published_title."\n".$n->published_body));
            $this->audit->log($actor->id, $actor->role, 'PATIENT_NOTE_PUBLISHED', "note_id={$n->id} version={$n->published_version}", $n->clinic_id);

            return $n;
        });
    }

    public function withdraw(PatientVisibleNote $note, Doctor $doctor, User $actor, string $reason): PatientVisibleNote
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new ClinicalException('Give a reason (at least 5 characters) for withdrawing this note.');
        }

        return DB::transaction(function () use ($note, $doctor, $actor, $reason) {
            $n = $this->lockedOwned($note, $doctor);
            if ($n->status !== PatientVisibleNote::PUBLISHED) {
                throw new ClinicalException('Only a published note can be withdrawn.', ClinicalException::CONFLICT);
            }
            $n->forceFill(['status' => PatientVisibleNote::WITHDRAWN, 'withdrawn_at' => now(), 'withdrawn_reason' => mb_substr($reason, 0, 250)])->save();
            $this->event($n, 'withdrawn', $actor, $reason);
            $this->audit->log($actor->id, $actor->role, 'PATIENT_NOTE_WITHDRAWN', "note_id={$n->id}", $n->clinic_id);

            return $n;
        });
    }

    /** Called when the patient opens a published note (history of who saw what, ids only). */
    public function recordView(PatientVisibleNote $note, User $viewer): void
    {
        $this->event($note, 'viewed', $viewer);
        $this->audit->log($viewer->id, $viewer->role, 'PATIENT_NOTE_VIEWED', "note_id={$note->id} version={$note->published_version}", $note->clinic_id);
    }

    private function lockedOwned(PatientVisibleNote $note, Doctor $doctor): PatientVisibleNote
    {
        $n = PatientVisibleNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
        if ((int) $n->doctor_id !== (int) $doctor->id) {
            throw new ClinicalException('Only the author can change this note.', ClinicalException::FORBIDDEN);
        }

        return $n;
    }

    private function event(PatientVisibleNote $n, string $event, User $actor, ?string $detail = null, ?string $hash = null): void
    {
        PatientVisibleNoteEvent::query()->create(['note_id' => $n->id, 'event' => $event, 'version' => (int) $n->published_version, 'actor_user_id' => $actor->id,
            'actor_role' => $actor->role, 'content_hash' => $hash, 'detail' => $detail !== null ? mb_substr($detail, 0, 250) : null]);
    }
}
