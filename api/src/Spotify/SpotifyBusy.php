<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Library\Application\Port\SourceBusy;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Spotify's "not now": a 429 (rate limit over a 30 s window) or a 5xx, with the wait it names in Retry-After. */
final class SpotifyBusy
{
    /** @throws SourceBusy when the status says so */
    public static function check(int $status, ResponseInterface $response, string $what): void
    {
        if (429 === $status || $status >= 500) {
            $retryAfter = (int) ($response->getHeaders(false)['retry-after'][0] ?? null);

            throw new SourceBusy(max(1, $retryAfter), \sprintf('Spotify answered %s with %d.', $what, $status));
        }
    }
}
