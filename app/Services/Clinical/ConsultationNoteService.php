<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\ConsultationNote;
use App\Models\ConsultationNoteAddendum;
use App\Models\Doctor;
use App\Models\DoctorNoteTemplate;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * One consultation note per appointment (UNIQUE appointment_id in the original schema).
 * draft (editable) --sign--> signed (immutable; SHA-256 content hash). Later corrections are append-only addenda.
 */
class ConsultationNoteService
{
    public const FIELDS = ['chief_complaint', 'examination', 'assessment', 'plan', 'follow_up'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string,?string> $d */
    public function saveDraft(Appointment $appointment, Doctor $doctor, User $actor, array $d, ?int $templateId = null): ConsultationNote
    {
        return DB::transaction(function () use ($appointment, $doctor, $actor, $d, $templateId) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->assertOwns($appt, $doctor);
            $note = ConsultationNote::query()->where('appointment_id', $appt->id)->lockForUpdate()->first();
            if ($note && $note->status === ConsultationNote::STATUS_SIGNED) {
                throw new ClinicalException('This note is signed and cannot be edited. Add an addendum instead.', ClinicalException::CONFLICT);
            }
            if (! ClinicalRules::editable($appt)) {
                throw new ClinicalException('Notes can only be edited while the patient is checked in or in consultation.');
            }
            if ($templateId !== null && ! DoctorNoteTemplate::query()->where('id', $templateId)->where('doctor_id', $doctor->id)->exists()) {
                throw new ClinicalException('That template is not yours.', ClinicalException::FORBIDDEN);
            }
            $fields = [];
            foreach (self::FIELDS as $f) {
                $v = isset($d[$f]) ? trim((string) $d[$f]) : '';
                $fields[$f] = $v === '' ? null : $v;
            }
            $note ??= new ConsultationNote(['appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $appt->patient_id]);
            $source = $templateId ? 'template' : ((($d['dictated'] ?? false) || $note->source === 'voice') ? 'voice' : 'typed');   // once dictation was used the provenance stays 'voice'
            $note->fill($fields + ['source' => $source, 'template_id' => $templateId]);
            $note->family_member_id = $appt->family_member_id;                            // M6c: attribute to who actually received care
            $note->save();
            if ($source === 'voice') {
                // Audit that the reviewed text was dictated; never the text itself, never audio (none is received or stored).
                $this->audit->log($actor->id, $actor->role, 'CONSULTATION_NOTE_DICTATED', "note_id={$note->id} appointment_id={$appt->id}");
            }
            $this->audit->log($actor->id, $actor->role, 'CONSULTATION_NOTE_SAVED', "note_id={$note->id} appointment_id={$appt->id}");

            return $note;
        });
    }

    public function sign(ConsultationNote $note, Doctor $doctor, User $actor): ConsultationNote
    {
        return DB::transaction(function () use ($note, $doctor, $actor) {
            $locked = ConsultationNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the author can sign this note.', ClinicalException::FORBIDDEN);
            }
            if ($locked->status === ConsultationNote::STATUS_SIGNED) {
                throw new ClinicalException('This note is already signed.', ClinicalException::CONFLICT);
            }
            if (blank($locked->chief_complaint) && blank($locked->assessment)) {
                throw new ClinicalException('A note needs at least a chief complaint or an assessment before it can be signed.');
            }
            $locked->forceFill(['status' => ConsultationNote::STATUS_SIGNED, 'signed_at' => now()]);
            $locked->content_hash = $this->hashOf($locked);
            $locked->save();
            $this->audit->log($actor->id, $actor->role, 'CONSULTATION_NOTE_SIGNED', "note_id={$locked->id}");

            return $locked;
        });
    }

    public function addAddendum(ConsultationNote $note, Doctor $doctor, User $actor, string $body): ConsultationNoteAddendum
    {
        $body = trim($body);
        if (mb_strlen($body) < 3) {
            throw new ClinicalException('The addendum is empty.');
        }

        return DB::transaction(function () use ($note, $doctor, $actor, $body) {
            $locked = ConsultationNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the author can add to this note.', ClinicalException::FORBIDDEN);
            }
            if ($locked->status !== ConsultationNote::STATUS_SIGNED) {
                throw new ClinicalException('Addenda are for signed notes. Edit the draft instead.');
            }
            $a = ConsultationNoteAddendum::create(['consultation_note_id' => $locked->id, 'doctor_id' => $doctor->id, 'body' => $body]);
            $this->audit->log($actor->id, $actor->role, 'CONSULTATION_NOTE_ADDENDUM', "note_id={$locked->id} addendum_id={$a->id}");

            return $a;
        });
    }

    /** @return 'ok'|'tampered'|'unsigned' */
    public function verifyIntegrity(ConsultationNote $note): string
    {
        if ($note->status !== ConsultationNote::STATUS_SIGNED || $note->content_hash === null) {
            return 'unsigned';
        }

        return hash_equals($note->content_hash, $this->hashOf($note)) ? 'ok' : 'tampered';
    }

    public function hashOf(ConsultationNote $n): string
    {
        return hash('sha256', json_encode([
            'v' => 1, 'appointment' => (int) $n->appointment_id, 'doctor' => (int) $n->doctor_id, 'patient' => (int) $n->patient_id,
            'f' => array_map(fn ($f) => $n->{$f}, self::FIELDS),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function assertOwns(Appointment $a, Doctor $doctor): void
    {
        if ((int) $a->doctor_id !== (int) $doctor->id) {
            throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
        }
    }
}
