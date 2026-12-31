<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

/**
 * Deezer refused for now ($busy: 429, HTTP 200 with an error object, an answer it should not give) or is down (5xx, no
 * answer): nothing learned about the track. Asking again makes sense from $retryAt on.
 */
final class DeezerUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $busy, public readonly \DateTimeImmutable $retryAt, ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
