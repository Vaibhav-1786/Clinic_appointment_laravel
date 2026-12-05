<?php

namespace App\Services\Clinical\Interactions;

use App\Models\DrugInteraction;
use App\Models\Medicine;

/**
 * Looks drugs up in the clinic's own `medicines` catalogue and pairs in `drug_interactions` (the tables inherited from
 * the original application). It is only as good as the data in those tables: out of the box there are NO rows, and the
 * optional ClinicalReferenceDemoSeeder adds a SMALL, ILLUSTRATIVE demonstration set. This is NOT a licensed clinical
 * drug database and must not be relied on as production decision support.
 */
class LocalCatalogueProvider implements InteractionProvider
{
    public function key(): string
    {
        return 'local-catalogue';
    }

    public function label(): string
    {
        return 'Local medicine catalogue — limited demonstration data, not a licensed clinical database';
    }

    public function find(array $drugs): array
    {
        $ids = [];       // index in $drugs => medicine id
        $unresolved = [];
        foreach ($drugs as $i => $drug) {
            $id = $this->resolve($drug['name'], $drug['medicine_id'] ?? null);
            if ($id === null) {
                $unresolved[] = $drug['name'];
            } else {
                $ids[$i] = $id;
            }
        }

        $found = [];
        $unique = array_values(array_unique($ids));
        if (count($unique) >= 2) {
            $rows = DrugInteraction::query()->whereIn('medicine_a_id', $unique)->whereIn('medicine_b_id', $unique)
                ->with(['medicineA:id,name', 'medicineB:id,name'])->get();
            foreach ($rows as $r) {
                $found[] = [
                    'a' => $r->medicineA->name, 'b' => $r->medicineB->name,
                    'severity' => $r->severity ?? 'moderate', 'description' => $r->description, 'source' => $r->source ?: 'legacy',
                ];
            }
        }

        return ['interactions' => $found, 'unresolved' => $unresolved];
    }

    private function resolve(string $name, ?int $medicineId): ?int
    {
        if ($medicineId !== null) {
            return Medicine::query()->whereKey($medicineId)->value('id');
        }
        foreach (array_unique([mb_strtolower(trim($name)), self::normalise($name)]) as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $id = Medicine::query()->whereRaw('LOWER(name) = ?', [$candidate])->orWhereRaw('LOWER(generic_name) = ?', [$candidate])->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        return null;
    }

    /** "Warfarin 5 mg tablets" -> "warfarin" */
    public static function normalise(string $name): string
    {
        $n = mb_strtolower($name);
        $n = preg_replace('/\b\d+(\.\d+)?\s*(mg|mcg|µg|g|ml|iu|%)\b/u', ' ', $n);
        $n = preg_replace('/\b(tablets?|tabs?|capsules?|caps?|syrup|injection|inj|suspension|drops?|cream|ointment)\b/u', ' ', $n);

        return trim(preg_replace('/\s+/', ' ', $n));
    }
}
