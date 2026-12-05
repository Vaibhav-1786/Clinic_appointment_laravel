<?php

namespace App\Services\Clinical\Interactions;

use App\Models\Medicine;
use App\Models\Prescription;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orchestrates the provider and the allergy screen and decides how failures are reported:
 *  - provider throws        -> status "unavailable" (finalizing then needs an explicit acknowledgement). Never "clear".
 *  - drug unknown to source -> listed under "unchecked" (it was not checked; this is not the same as "no interaction").
 * Allergy screening is independent of the provider, so it still works when the provider is down.
 */
class InteractionChecker
{
    public function __construct(private readonly InteractionProvider $provider) {}

    public function check(Prescription $rx): InteractionReport
    {
        $items = $rx->prescriptionItems()->get();
        $drugs = $items->map(fn ($i) => ['name' => $i->medicine_name, 'medicine_id' => $i->medicine_id])->all();
        $allergies = $this->allergyAlerts((string) ($rx->family_member_id ? (\App\Models\FamilyMember::query()->where('id', $rx->family_member_id)->where('patient_id', $rx->patient_id)->value('allergies') ?? '') : ($rx->patient()->value('allergies') ?? '')), $items->all());
        $now = now()->toIso8601String();

        try {
            $r = $this->provider->find($drugs);
        } catch (Throwable $e) {
            Log::error('Drug interaction provider failed', ['provider' => $this->provider->key(), 'exception' => $e::class]);   // no clinical data in logs

            return new InteractionReport(InteractionReport::UNAVAILABLE, $this->provider->key(), $this->provider->label(), [], array_column($drugs, 'name'), $allergies, $now,
                $e instanceof ProviderUnavailableException && $this->provider instanceof UnconfiguredProvider
                    ? 'No licensed drug-interaction provider is configured (Blocked / Awaiting Licensed Provider), so this prescription has NOT been checked for drug-drug interactions.'
                    : 'The interaction service could not be reached, so this prescription has NOT been checked.');
        }

        usort($r['interactions'], fn ($a, $b) => (InteractionReport::SEVERITY_ORDER[$b['severity']] ?? 0) <=> (InteractionReport::SEVERITY_ORDER[$a['severity']] ?? 0));
        $status = $r['interactions'] !== [] ? InteractionReport::WARNINGS : InteractionReport::CLEAR;

        $version = $this->provider instanceof ReportsDatasetVersion ? $this->provider->datasetVersion() : null;

        return new InteractionReport($status, $this->provider->key(), $this->provider->label(), $r['interactions'], $r['unresolved'], $allergies, $now, null, $version);
    }

    /**
     * Matches the patient's free-text allergies against each drug's name and the catalogue's allergen tags.
     * Substring matching on tokens of 3+ letters. It does NOT know drug classes (e.g. penicillin -> amoxicillin) unless the
     * catalogue's allergen_tags say so: a documented limitation.
     *
     * @param  iterable<\App\Models\PrescriptionItem>  $items
     * @return list<array{allergy:string,drug:string,basis:string}>
     */
    public function allergyAlerts(string $allergies, iterable $items): array
    {
        $tokens = array_values(array_filter(array_map(fn ($t) => mb_strtolower(trim($t)), preg_split('/[,;\n\/]+|\band\b/i', $allergies) ?: []), fn ($t) => mb_strlen($t) >= 3));
        if ($tokens === []) {
            return [];
        }
        $alerts = [];
        foreach ($items as $item) {
            $name = mb_strtolower($item->medicine_name);
            $tags = '';
            if ($item->medicine_id) {
                $m = Medicine::query()->select('generic_name', 'allergen_tags')->find($item->medicine_id);
                $tags = mb_strtolower(($m?->generic_name ?? '').' '.($m?->allergen_tags ?? ''));
            }
            foreach ($tokens as $t) {
                if (str_contains($name, $t)) {
                    $alerts[] = ['allergy' => $t, 'drug' => $item->medicine_name, 'basis' => 'drug name'];
                } elseif ($tags !== '' && str_contains($tags, $t)) {
                    $alerts[] = ['allergy' => $t, 'drug' => $item->medicine_name, 'basis' => 'catalogue allergen tags / generic name'];
                }
            }
        }

        return $alerts;
    }
}
