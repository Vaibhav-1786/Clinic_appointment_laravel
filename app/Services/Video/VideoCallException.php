<?php

namespace App\Services\Video;

use RuntimeException;

/** A refusal with an HTTP status and a stable machine code (never contains clinical data). */
class VideoCallException extends RuntimeException
{
    public function __construct(public readonly string $codeName, public readonly int $http, public readonly array $extra = [])
    {
        parent::__construct($codeName);
    }
}
