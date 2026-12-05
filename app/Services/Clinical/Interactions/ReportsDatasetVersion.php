<?php

namespace App\Services\Clinical\Interactions;

/** Optional capability: a provider that can say which dataset/release answered the query (stored in the prescription snapshot). */
interface ReportsDatasetVersion
{
    public function datasetVersion(): ?string;
}
