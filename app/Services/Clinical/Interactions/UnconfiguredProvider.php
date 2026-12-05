<?php

namespace App\Services\Clinical\Interactions;

/**
 * Used when INTERACTION_PROVIDER=none, or when 'external' is selected but no approved adapter/credentials exist.
 * Every check is reported as UNAVAILABLE — never as "no interactions". Status of this milestone item: Blocked / Awaiting Licensed Provider.
 */
class UnconfiguredProvider implements InteractionProvider
{
    public const KEY = 'unconfigured';

    public function __construct(private readonly string $reason = 'No licensed drug-interaction provider has been approved and configured.') {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'No licensed interaction provider configured (Blocked / Awaiting Licensed Provider)';
    }

    public function find(array $drugs): array
    {
        throw new ProviderUnavailableException($this->reason);
    }
}
