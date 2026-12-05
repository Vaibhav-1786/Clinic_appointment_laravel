<?php

namespace App\Services\Clinical\Interactions;

use RuntimeException;

/** Thrown by providers when no licensed source is configured or reachable. InteractionChecker turns it into an explicit "unavailable" report. */
class ProviderUnavailableException extends RuntimeException {}
