<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * The music source cannot answer now (Spotify: 429 rate limited, 5xx, or not reachable): nothing was read or changed.
 * Asking again after $retryAfterSeconds may work; a request answers 503 source_unavailable (SharedErrorCodes). Shared,
 * as every port a source adapter implements can meet it: reading, playing, refreshing her login.
 */
final class SourceBusy extends \RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds, string $message = 'The music source is busy.', ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
