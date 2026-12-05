<?php

namespace App\Services\Clinical\Interactions;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Vendor adapter contract for a LICENSED provider. Implemented only after a provider is approved; this repository ships NO vendor adapter
 * and NO vendor data. The adapter knows the vendor's wire format; ExternalHttpProvider owns credentials, timeouts, error handling and safety.
 */
interface InteractionAdapter
{
    /** Machine key stored with each snapshot, e.g. "vendorx-v3". */
    public function key(): string;

    public function label(): string;

    /** Configure auth headers / base URL on the request. Credentials come from config (environment) only. */
    public function prepare(PendingRequest $http, string $apiKey): PendingRequest;

    /** @param list<array{name:string, medicine_id:?int}> $drugs  @return array{method:string,path:string,body:array<string,mixed>} */
    public function buildRequest(array $drugs): array;

    /** Turn the vendor response into the provider-independent shape. Throw on anything unexpected. @return array{interactions: list<array{a:string,b:string,severity:string,description:?string,source:string}>, unresolved: list<string>, dataset_version: ?string} */
    public function parse(Response $response, array $drugs): array;
}
