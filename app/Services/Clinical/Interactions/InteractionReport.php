<?php

namespace App\Services\Clinical\Interactions;

/** Result of checking one prescription. Immutable value object; toArray() is what gets stored in the finalization snapshot. */
final class InteractionReport
{
    public const CLEAR = 'clear';             // nothing found IN THE LIMITED DATASET (never "safe")
    public const WARNINGS = 'warnings';
    public const UNAVAILABLE = 'unavailable'; // the check could not be performed

    public const SEVERITY_ORDER = ['mild' => 1, 'moderate' => 2, 'severe' => 3];

    /**
     * @param list<array<string,mixed>> $interactions
     * @param list<string> $unchecked
     * @param list<array{allergy:string,drug:string,basis:string}> $allergyAlerts
     */
    public function __construct(
        public readonly string $status,
        public readonly string $provider,
        public readonly string $providerLabel,
        public readonly array $interactions,
        public readonly array $unchecked,
        public readonly array $allergyAlerts,
        public readonly string $checkedAt,
        public readonly ?string $error = null,
        public readonly ?string $datasetVersion = null,
    ) {}

    public function highestSeverity(): ?string
    {
        $top = null;
        foreach ($this->interactions as $i) {
            if ($top === null || (self::SEVERITY_ORDER[$i['severity']] ?? 0) > (self::SEVERITY_ORDER[$top] ?? 0)) {
                $top = $i['severity'];
            }
        }

        return $top;
    }

    /** Finalizing needs an explicit, reasoned acknowledgement for: severe interactions, allergy matches, or a failed check. */
    public function requiresAcknowledgement(): bool
    {
        return $this->status === self::UNAVAILABLE || $this->allergyAlerts !== [] || $this->highestSeverity() === 'severe';
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status, 'provider' => $this->provider, 'provider_label' => $this->providerLabel,
            'interactions' => $this->interactions, 'unchecked' => $this->unchecked, 'allergy_alerts' => $this->allergyAlerts,
            'checked_at' => $this->checkedAt, 'error' => $this->error, 'dataset_version' => $this->datasetVersion,
        ];
    }
}
