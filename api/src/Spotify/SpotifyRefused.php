<?php

declare(strict_types=1);

namespace App\Spotify;

/** Spotify answered a call with a 4xx other than 429: the call was wrong for it, or not allowed. */
final class SpotifyRefused extends \RuntimeException
{
    public function __construct(public readonly int $status, string $method, string $path)
    {
        parent::__construct(\sprintf('Spotify refused %s %s with %d.', $method, $path, $status));
    }
}
