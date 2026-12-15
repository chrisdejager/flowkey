<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * The source cannot answer now (Spotify: 429 rate limited, or 5xx): nothing was read or changed. Asking again after
 * $retryAfterSeconds may work; an interactive request answers 503 source_unavailable.
 */
final class SourceBusy extends \RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds, string $message = 'The music source is busy.')
    {
        parent::__construct($message);
    }
}
