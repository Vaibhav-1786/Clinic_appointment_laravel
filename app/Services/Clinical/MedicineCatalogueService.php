<?php

namespace App\Services\Clinical;

use App\Models\Medicine;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Medicine catalogue management (admin). Rules:
 *  - a catalogue entry is identified by name + strength + dosage form (case/space-insensitive); exact duplicates are refused (also by a unique index);
 *  - entries are never deleted: they are deactivated (hidden from the prescribing search, refused for NEW prescription items);
 *  - editing or deactivating an entry NEVER rewrites prescriptions: prescription_items keep their own copy of the name, and finalized prescriptions are hashed + immutable;
 *  - every change is audited (ids + changed field NAMES only).
 */
class MedicineCatalogueService
{
    public const FORMS = ['tablet', 'capsule', 'syrup', 'suspension', 'injection', 'ointment', 'cream', 'gel', 'drops', 'inhaler', 'powder', 'patch', 'suppository', 'other'];

    public const FIELDS = ['name', 'generic_name', 'strength', 'dosage_form', 'category', 'allergen_tags', 'price', 'stock', 'expiry_date', 'supplier', 'batch_number'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function dedupeKey(string $name, ?string $strength, ?string $form): string
    {
        $n = fn (?string $v) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''));

        return mb_substr($n($name).'|'.$n($strength).'|'.$n($form), 0, 300);
    }

    /** @param array<string,mixed> $d validated */
    public function create(User $actor, array $d): Medicine
    {
        $d = $this->clean($d);
        try {
            return DB::transaction(function () use ($actor, $d) {
                $this->assertNoDuplicate($d, null);
                $m = new Medicine($d);
                $m->is_active = true;
                $m->dedupe_key = self::dedupeKey($d['name'], $d['strength'] ?? null, $d['dosage_form'] ?? null);
                $m->updated_at = now();
                $m->save();
                $this->audit->log($actor->id, $actor->role, 'MEDICINE_CATALOGUE_CREATED', "medicine_id={$m->id}");

                return $m;
            });
        } catch (QueryException $e) {
            throw $this->duplicateOrRethrow($e);
        }
    }

    /** @param array<string,mixed> $d validated */
    public function update(Medicine $medicine, User $actor, array $d): Medicine
    {
        $d = $this->clean($d);
        try {
            return DB::transaction(function () use ($medicine, $actor, $d) {
                $m = Medicine::query()->whereKey($medicine->id)->lockForUpdate()->firstOrFail();
                $this->assertNoDuplicate($d, $m->id);
                $m->fill($d);
                $changed = array_keys($m->getDirty());
                $m->dedupe_key = self::dedupeKey($d['name'], $d['strength'] ?? null, $d['dosage_form'] ?? null);
                $m->updated_at = now();
                $m->save();
                $this->audit->log($actor->id, $actor->role, 'MEDICINE_CATALOGUE_UPDATED', "medicine_id={$m->id} fields=".implode(',', array_diff($changed, ['dedupe_key', 'updated_at'])));

                return $m;
            });
        } catch (QueryException $e) {
            throw $this->duplicateOrRethrow($e);
        }
    }

    public function deactivate(Medicine $medicine, User $actor): Medicine
    {
        return $this->setActive($medicine, $actor, false);
    }

    public function reactivate(Medicine $medicine, User $actor): Medicine
    {
        return $this->setActive($medicine, $actor, true);
    }

    private function setActive(Medicine $medicine, User $actor, bool $active): Medicine
    {
        return DB::transaction(function () use ($medicine, $actor, $active) {
            $m = Medicine::query()->whereKey($medicine->id)->lockForUpdate()->firstOrFail();
            if ((bool) $m->is_active === $active) {
                return $m;                                               // idempotent: no duplicate audit row
            }
            $m->is_active = $active;
            $m->deactivated_at = $active ? null : now();
            $m->updated_at = now();
            $m->save();
            $this->audit->log($actor->id, $actor->role, $active ? 'MEDICINE_CATALOGUE_REACTIVATED' : 'MEDICINE_CATALOGUE_DEACTIVATED', "medicine_id={$m->id}");

            return $m;
        });
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private function clean(array $d): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $v = $d[$f] ?? null;
            $v = is_string($v) ? trim($v) : $v;
            $out[$f] = $v === '' ? null : $v;
        }
        $out['name'] = (string) $out['name'];
        $out['dosage_form'] = $out['dosage_form'] !== null ? mb_strtolower((string) $out['dosage_form']) : null;

        return $out;
    }

    private function assertNoDuplicate(array $d, ?int $exceptId): void
    {
        $key = self::dedupeKey($d['name'], $d['strength'] ?? null, $d['dosage_form'] ?? null);
        $q = Medicine::query()->where('dedupe_key', $key);
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }
        if ($q->exists()) {
            throw ValidationException::withMessages(['name' => 'A catalogue entry with this name, strength and dosage form already exists.']);
        }
    }

    private function duplicateOrRethrow(QueryException $e): \Throwable
    {
        return str_contains($e->getMessage(), 'uq_medicines_dedupe')
            ? ValidationException::withMessages(['name' => 'A catalogue entry with this name, strength and dosage form already exists.'])
            : $e;
    }
}
