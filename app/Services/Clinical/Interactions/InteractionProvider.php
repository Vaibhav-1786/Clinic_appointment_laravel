<?php

namespace App\Services\Clinical\Interactions;

/**
 * A source of drug-drug interaction knowledge. Implementations must THROW on failure (network, database, bad data);
 * InteractionChecker turns that into an explicit "unavailable" result — a failure is never reported as "no interactions".
 */
interface InteractionProvider
{
    /** Short machine name, stored in the finalization snapshot. */
    public function key(): string;

    /** Human label shown next to every result, including its coverage limits. */
    public function label(): string;

    /**
     * @param  list<array{name:string, medicine_id:?int}>  $drugs  as written on the prescription
     * @return array{interactions: list<array{a:string,b:string,severity:string,description:?string,source:string}>, unresolved: list<string>}
     *         `unresolved` = drugs the source does not know at all (these were NOT checked).
     */
    public function find(array $drugs): array;
}
