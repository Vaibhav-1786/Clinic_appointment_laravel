<?php

namespace App\Services\Clinical;

use App\Models\Appointment;
use App\Models\CareChecklistEvent;
use App\Models\CareChecklistItem;
use App\Models\Doctor;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Patient care checklist — a to-do list for the care team, NOT decision support: the system never proposes, orders or infers items.
 * Every item belongs to one appointment (hence one patient, one clinic and, M6c, one family member). Items are never deleted:
 * status changes and edits are written to an append-only event table, with the responsible user and time.
 */
class CareChecklistService
{
    /** A checklist can be worked on from confirmation until the visit is completed (not after cancellation / no-show). */
    public const OPEN_STATUSES = ['CONFIRMED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{item_text:string,category:string,due_date?:?string} $d */
    public function add(Appointment $appointment, Doctor $doctor, User $actor, array $d): CareChecklistItem
    {
        return DB::transaction(function () use ($appointment, $doctor, $actor, $d) {
            $appt = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->assertDoctorOwns($appt, $doctor);
            $this->assertOpen($appt);
            $this->assertCategory($d['category'] ?? '');
            $text = trim((string) ($d['item_text'] ?? ''));
            if ($text === '') {
                throw new ClinicalException('Enter the checklist item.');
            }
            if (CareChecklistItem::query()->where('appointment_id', $appt->id)->count() >= 50) {
                throw new ClinicalException('A visit can have at most 50 checklist items.');
            }
            $item = new CareChecklistItem(['appointment_id' => $appt->id, 'patient_id' => $appt->patient_id, 'doctor_id' => $doctor->id,
                'item_text' => mb_substr($text, 0, 255), 'category' => $d['category'], 'due_date' => $d['due_date'] ?? null]);
            $item->forceFill(['status' => CareChecklistItem::PENDING, 'family_member_id' => $appt->family_member_id, 'clinic_id' => $appt->clinic_id, 'created_by_user_id' => $actor->id])->save();
            $this->event($item, 'created', null, CareChecklistItem::PENDING, $actor);
            $this->audit->log($actor->id, $actor->role, 'CARE_CHECKLIST_ITEM_ADDED', "item_id={$item->id} appointment_id={$appt->id}", $appt->clinic_id);

            return $item;
        });
    }

    /** Text / category / due date may be edited by the owning doctor while the item is still pending. */
    public function edit(CareChecklistItem $item, Doctor $doctor, User $actor, array $d): CareChecklistItem
    {
        return DB::transaction(function () use ($item, $doctor, $actor, $d) {
            $locked = CareChecklistItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->doctor_id !== (int) $doctor->id) {
                throw new ClinicalException('Only the doctor who created this item can edit it.', ClinicalException::FORBIDDEN);
            }
            if ($locked->status !== CareChecklistItem::PENDING) {
                throw new ClinicalException('Only pending items can be edited. Reopen it first.', ClinicalException::CONFLICT);
            }
            $this->assertCategory($d['category'] ?? '');
            $text = trim((string) ($d['item_text'] ?? ''));
            if ($text === '') {
                throw new ClinicalException('Enter the checklist item.');
            }
            $locked->forceFill(['item_text' => mb_substr($text, 0, 255), 'category' => $d['category'], 'due_date' => $d['due_date'] ?? null])->save();
            $this->event($locked, 'edited', $locked->status, $locked->status, $actor);
            $this->audit->log($actor->id, $actor->role, 'CARE_CHECKLIST_ITEM_EDITED', "item_id={$locked->id}", $locked->clinic_id);

            return $locked;
        });
    }

    /**
     * pending|completed|skipped. A skip needs a reason (≥5 chars). Reopening (→ pending) is allowed and recorded.
     * Authorization of WHO may do this is the controller's job (policy); this method re-checks the data rules under a row lock.
     */
    public function setStatus(CareChecklistItem $item, User $actor, string $to, ?string $reason = null): CareChecklistItem
    {
        if (! in_array($to, CareChecklistItem::STATUSES, true)) {
            throw new ClinicalException('Choose pending, completed or skipped.');
        }
        $reason = $reason !== null ? trim($reason) : null;
        if ($to === CareChecklistItem::SKIPPED && mb_strlen((string) $reason) < 5) {
            throw new ClinicalException('Give a reason (at least 5 characters) for skipping this item.');
        }

        return DB::transaction(function () use ($item, $actor, $to, $reason) {
            $locked = CareChecklistItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $appt = Appointment::query()->findOrFail($locked->appointment_id);
            $this->assertOpen($appt);
            $from = $locked->status;
            if ($from === $to) {
                throw new ClinicalException('The item is already '.$to.'.', ClinicalException::CONFLICT);
            }
            $locked->forceFill([
                'status' => $to,
                'is_done' => $to === CareChecklistItem::COMPLETED,
                'done_at' => $to === CareChecklistItem::COMPLETED ? now() : null,
                'status_changed_by_user_id' => $actor->id,
                'status_changed_at' => now(),
                'skipped_reason' => $to === CareChecklistItem::SKIPPED ? mb_substr((string) $reason, 0, 250) : null,
            ])->save();
            $this->event($locked, 'status_changed', $from, $to, $actor, $to === CareChecklistItem::SKIPPED ? $reason : null);
            $this->audit->log($actor->id, $actor->role, 'CARE_CHECKLIST_STATUS_CHANGED', "item_id={$locked->id} {$from}->{$to}", $locked->clinic_id);

            return $locked;
        });
    }

    /** @return array{total:int,completed:int,skipped:int,pending:int,percent:int} skipped items are excluded from the percentage. */
    public static function progress(iterable $items): array
    {
        $c = collect($items);
        $done = $c->where('status', CareChecklistItem::COMPLETED)->count();
        $skipped = $c->where('status', CareChecklistItem::SKIPPED)->count();
        $pending = $c->where('status', CareChecklistItem::PENDING)->count();
        $denominator = $done + $pending;

        return ['total' => $c->count(), 'completed' => $done, 'skipped' => $skipped, 'pending' => $pending, 'percent' => $denominator === 0 ? 0 : (int) floor($done * 100 / $denominator)];
    }

    private function event(CareChecklistItem $item, string $event, ?string $from, ?string $to, User $actor, ?string $note = null): void
    {
        CareChecklistEvent::query()->create(['item_id' => $item->id, 'event' => $event, 'from_status' => $from, 'to_status' => $to,
            'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'note' => $note !== null ? mb_substr($note, 0, 250) : null]);
    }

    private function assertDoctorOwns(Appointment $a, Doctor $d): void
    {
        if ((int) $a->doctor_id !== (int) $d->id) {
            throw new ClinicalException('This is not your appointment.', ClinicalException::FORBIDDEN);
        }
    }

    private function assertOpen(Appointment $a): void
    {
        if (! in_array($a->status, self::OPEN_STATUSES, true)) {
            throw new ClinicalException('The checklist cannot be changed for a cancelled or missed appointment.', ClinicalException::CONFLICT);
        }
    }

    private function assertCategory(string $c): void
    {
        if (! isset(CareChecklistItem::CATEGORIES[$c])) {
            throw new ClinicalException('Choose a valid category.');
        }
    }
}
