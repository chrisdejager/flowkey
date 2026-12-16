<?php

declare(strict_types=1);

namespace App\Spotify;

/**
 * Spotify answered a call with a 4xx other than 429: the call was wrong for it, or not allowed. $reason is the body's
 * `error.reason` when it has one (the player's errors do: NO_ACTIVE_DEVICE, PREMIUM_REQUIRED, …).
 */
final class SpotifyRefused extends \RuntimeException
{
    public function __construct(public readonly int $status, string $method, string $path, public readonly ?string $reason = null)
    {
        parent::__construct(\sprintf('Spotify refused %s %s with %d%s.', $method, $path, $status, null === $reason ? '' : ' ('.$reason.')'));
    }
}
