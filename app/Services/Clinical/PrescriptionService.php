<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Services\Appointments\ClinicTime;
use App\Services\AuditLogger;
use App\Services\Clinical\Interactions\InteractionChecker;
use App\Services\Clinical\Interactions\InteractionReport;
use Illuminate\Support\Facades\DB;

/**
 * Prescription lifecycle:  draft  --finalize-->  finalized  --cancel-->  cancelled
 *  - Only a draft can be edited. Finalizing re-runs the interaction/allergy check on the exact items being issued,
 *    stores the result + a SHA-256 content hash, and makes the content immutable (also enforced in the models).
 *  - Every mutation locks the prescription row (SELECT ... FOR UPDATE), so two simultaneous finalize/cancel requests
 *    cannot both succeed.
 */
class PrescriptionService
{
    public const MAX_ITEMS = 25;

    public function __construct(private readonly InteractionChecker $checker, private readonly AuditLogger $audit) {}

    /** The doctor's open draft for this appointment (created on first use). Locks the appointment so two tabs cannot create two drafts. */
    public function draftFor(Appointment $appointment, Doctor $doctor, User $actor): Prescription
    {
        return DB::transaction(function () use ($appointment, $doctor, $actor) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->assertOwnsAndEditable($appt, $doctor);
            $existing = Prescription::query()->where('appointment_id', $appt->id)->where('doctor_id', $doctor->id)->where('status', Prescription::STATUS_DRAFT)->first();
            if ($existing) {
                return $existing;
            }
            $rx = new Prescription([
                'appointment_id' => $appt->id, 'doctor_id' => $doctor->id, 'patient_id' => $appt->patient_id, 'clinic_id' => $appt->clinic_id,
                'diagnosis_text' => $appt->diagnoses()->orderByDesc('is_primary')->orderBy('id')->value('diagnosis_text'),
                'prescription_date' => ClinicTime::today()->toDateString(),
            ]);
            $rx->status = Prescription::STATUS_DRAFT;
            $rx->family_member_id = $appt->family_member_id;                              // M6c: attribute to who actually received care
            $rx->save();
            $this->audit->log($actor->id, $actor->role, 'PRESCRIPTION_DRAFT_CREATED', "prescription_id={$rx->id} appointment_id={$appt->id}");

            return $rx;
        });
    }

    public function updateHeader(Prescription $rx, Doctor $doctor, array $d): Prescription
    {
        return $this->withDraft($rx, $doctor, function (Prescription $locked, Appointment $appt) use ($d) {
            $this->assertEditable($appt);
            $locked->fill(['diagnosis_text' => $d['diagnosis_text'] ?? null, 'notes' => $d['notes'] ?? null])->save();

            return $locked;
        });
    }

    /** @param array<string,mixed> $d validated item fields */
    public function addItem(Prescription $rx, Doctor $doctor, User $actor, array $d): PrescriptionItem
    {
        return $this->withDraft($rx, $doctor, function (Prescription $locked, Appointment $appt) use ($d, $actor) {
            $this->assertEditable($appt);
            if ($locked->prescriptionItems()->count() >= self::MAX_ITEMS) {
                throw new ClinicalException('A prescription can have at most '.self::MAX_ITEMS.' medicines.');
            }
            $medicineId = $d['medicine_id'] ?? null;
            $name = trim((string) ($d['medicine_name'] ?? ''));
            if ($medicineId) {
                $med = Medicine::query()->find($medicineId);
                if (! $med) {
                    throw new ClinicalException('That medicine is not in the catalogue.');
                }
                if (! $med->is_active) {
                    // Deactivated entries cannot be newly prescribed; existing prescriptions are never touched (items keep their own name copy).
                    throw new ClinicalException('That medicine has been deactivated in the catalogue and cannot be newly prescribed.');
                }
                $name = $name !== '' ? $name : $med->name;
            }
            if ($name === '') {
                throw new ClinicalException('Enter a medicine name.');
            }
            if ($locked->prescriptionItems()->whereRaw('LOWER(medicine_name) = ?', [mb_strtolower($name)])->exists()) {
                throw new ClinicalException('That medicine is already on this prescription.');
            }
            $item = new PrescriptionItem([
                'prescription_id' => $locked->id, 'medicine_id' => $medicineId, 'medicine_name' => $name,
                'dosage' => $d['dosage'] ?? null, 'frequency' => $d['frequency'] ?? null, 'duration' => $d['duration'] ?? null,
                'before_after_food' => $d['before_after_food'] ?? 'after', 'quantity' => $d['quantity'] ?? 1,
                'instructions' => $d['instructions'] ?? null,
            ]);
            $item->save();
            $this->audit->log($actor->id, $actor->role, 'PRESCRIPTION_ITEM_ADDED', "prescription_id={$locked->id} item_id={$item->id}");

            return $item;
        });
    }

    public function removeItem(Prescription $rx, PrescriptionItem $item, Doctor $doctor): void
    {
        $this->withDraft($rx, $doctor, function (Prescription $locked, Appointment $appt) use ($item) {
            $this->assertEditable($appt);
            if ((int) $item->prescription_id !== (int) $locked->id) {
                throw new ClinicalException('That item is not on this prescription.', ClinicalException::FORBIDDEN);
            }
            $item->delete();
        });
    }

    public function discardDraft(Prescription $rx, Doctor $doctor, User $actor): void
    {
        $this->withDraft($rx, $doctor, function (Prescription $locked) use ($actor) {
            $id = $locked->id;
            $locked->delete();   // items cascade at the database level
            $this->audit->log($actor->id, $actor->role, 'PRESCRIPTION_DRAFT_DISCARDED', "prescription_id={$id}");
        });
    }

    public function check(Prescription $rx): InteractionReport
    {
        return $this->checker->check($rx);
    }

    /**
     * Finalize. Re-checks interactions inside the lock so the stored snapshot describes exactly what was issued.
     * Severe interactions, allergy matches or an unavailable check need $acknowledge=true plus a reason (>= 10 characters).
     */
    public function finalize(Prescription $rx, Doctor $doctor, User $actor, bool $acknowledge = false, ?string $reason = null): Prescription
    {
        return $this->withDraft($rx, $doctor, function (Prescription $locked, Appointment $appt) use ($actor, $acknowledge, $reason) {
            if (! ClinicalRules::editable($appt) && $appt->status !== 'COMPLETED') {
                throw new ClinicalException('This appointment is no longer open for prescribing.');
            }
            if (! $locked->prescriptionItems()->exists()) {
                throw new ClinicalException('Add at least one medicine before finalizing.');
            }
            $report = $this->checker->check($locked);
            $reason = $reason !== null ? trim($reason) : null;
            if ($report->requiresAcknowledgement()) {
                if (! $acknowledge || $reason === null || mb_strlen($reason) < 10) {
                    throw new ClinicalException('This prescription has warnings that need your explicit acknowledgement. Review them, tick the confirmation and give a reason of at least 10 characters.');
                }
            }
            $locked->forceFill([
                'status' => Prescription::STATUS_FINALIZED, 'finalized_at' => now(), 'finalized_by_user_id' => $actor->id,
                'interaction_status' => $report->status, 'interaction_snapshot' => $report->toArray(),
                'interaction_ack_reason' => $report->requiresAcknowledgement() ? $reason : null,
            ]);
            $locked->content_hash = $this->hashOf($locked->setRelation('prescriptionItems', $locked->prescriptionItems()->orderBy('id')->get()));
            $locked->save();
            $this->audit->log($actor->id, $actor->role, 'PRESCRIPTION_FINALIZED', "prescription_id={$locked->id} interaction_status={$report->status}".($report->requiresAcknowledgement() ? ' acknowledged=yes' : ''));

            return $locked;
        }, allowCompleted: true);
    }

    /** Cancelling keeps the record (and its hash) for the audit trail; the replacement is a new prescription. */
    public function cancel(Prescription $rx, Doctor $doctor, User $actor, string $reason): Prescription
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new ClinicalException('Give a reason for cancelling (at least 5 characters).');
        }

        return DB::transaction(function () use ($rx, $doctor, $actor, $reason) {
            $locked = Prescription::query()->whereKey($rx->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the prescribing doctor can cancel a prescription.', ClinicalException::FORBIDDEN);
            }
            if ($locked->status !== Prescription::STATUS_FINALIZED) {
                throw new ClinicalException('Only a finalized prescription can be cancelled.');
            }
            $locked->forceFill(['status' => Prescription::STATUS_CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 255)])->save();
            $this->audit->log($actor->id, $actor->role, 'PRESCRIPTION_CANCELLED', "prescription_id={$locked->id}");

            return $locked;
        });
    }

    /** @return 'ok'|'tampered'|'legacy'|'draft' */
    public function verifyIntegrity(Prescription $rx): string
    {
        if ($rx->status === Prescription::STATUS_DRAFT) {
            return 'draft';
        }
        if ($rx->content_hash === null) {
            return 'legacy';   // finalized by the original application, before hashing existed
        }
        $rx->load(['prescriptionItems' => fn ($q) => $q->orderBy('id')]);

        return hash_equals($rx->content_hash, $this->hashOf($rx)) ? 'ok' : 'tampered';
    }

    /** Canonical, order-stable representation of everything a pharmacist or patient relies on. */
    public function hashOf(Prescription $rx): string
    {
        $items = $rx->prescriptionItems->sortBy('id')->map(fn ($i) => [
            $i->medicine_id, $i->medicine_name, $i->dosage, $i->frequency, $i->duration, $i->before_after_food, $i->quantity, $i->instructions,
        ])->values()->all();

        return hash('sha256', json_encode([
            'v' => 1, 'appointment' => (int) $rx->appointment_id, 'patient' => (int) $rx->patient_id, 'doctor' => (int) $rx->doctor_id, 'clinic' => (int) $rx->clinic_id,
            'date' => $rx->prescription_date?->toDateString(), 'diagnosis' => $rx->diagnosis_text, 'notes' => $rx->notes, 'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Locks the prescription + appointment rows, checks ownership/draft, runs $fn. */
    private function withDraft(Prescription $rx, Doctor $doctor, callable $fn, bool $allowCompleted = false): mixed
    {
        return DB::transaction(function () use ($rx, $doctor, $fn) {
            $appt = Appointment::query()->whereKey($rx->appointment_id)->lockForUpdate()->firstOrFail();
            $locked = Prescription::query()->whereKey($rx->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->doctor_id !== (int) $doctor->id || (int) $appt->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('This is not your prescription.', ClinicalException::FORBIDDEN);
            }
            if ($locked->status !== Prescription::STATUS_DRAFT) {
                throw new ClinicalException('This prescription is already '.$locked->status.' and can no longer be edited.', ClinicalException::CONFLICT);
            }

            return $fn($locked, $appt);
        });
    }

    private function assertOwnsAndEditable(Appointment $a, Doctor $doctor): void
    {
        if ((int) $a->doctor_id !== (int) $doctor->id) {
            throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
        }
        $this->assertEditable($a);
    }

    private function assertEditable(Appointment $a): void
    {
        if (! ClinicalRules::editable($a)) {
            throw new ClinicalException('Prescriptions can only be drafted while the patient is checked in or in consultation.');
        }
    }
}
