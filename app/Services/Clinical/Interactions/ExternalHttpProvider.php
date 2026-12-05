<?php

namespace App\Services\Clinical\Interactions;

use Illuminate\Support\Facades\Http;

/**
 * Provider-independent external-service wrapper. Safe behaviour is enforced here, not in each vendor adapter:
 *  - credentials only from config (env); never logged, never sent to the browser;
 *  - hard connect/total timeouts, a small retry budget;
 *  - any transport error, non-2xx status or unparsable body THROWS, so the checker reports "unavailable" (fail closed);
 *  - only drug names and catalogue ids leave the server: no patient identifier, allergy or other clinical data is sent;
 *  - the response's dataset version is kept for the prescription snapshot.
 */
class ExternalHttpProvider implements InteractionProvider, ReportsDatasetVersion
{
    private ?string $version = null;

    public function __construct(
        private readonly InteractionAdapter $adapter,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeoutSeconds = 5,
    ) {}

    public function key(): string
    {
        return $this->adapter->key();
    }

    public function label(): string
    {
        return $this->adapter->label();
    }

    public function datasetVersion(): ?string
    {
        return $this->version;
    }

    public function find(array $drugs): array
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new ProviderUnavailableException('The external interaction provider is not fully configured.');
        }
        $req = $this->adapter->buildRequest($drugs);
        $http = $this->adapter->prepare(
            Http::baseUrl($this->baseUrl)->connectTimeout(min(3, $this->timeoutSeconds))->timeout($this->timeoutSeconds)->retry(1, 150, throw: false)->acceptJson(),
            $this->apiKey,
        );
        $response = $http->send(strtoupper($req['method']), ltrim($req['path'], '/'), strtoupper($req['method']) === 'GET' ? ['query' => $req['body']] : ['json' => $req['body']]);
        if (! $response->successful()) {
            throw new ProviderUnavailableException('The interaction service returned status '.$response->status().'.');   // body deliberately not included
        }
        $parsed = $this->adapter->parse($response, $drugs);
        $this->version = isset($parsed['dataset_version']) && $parsed['dataset_version'] !== '' ? mb_substr((string) $parsed['dataset_version'], 0, 60) : null;

        return ['interactions' => $parsed['interactions'], 'unresolved' => $parsed['unresolved']];
    }
}
