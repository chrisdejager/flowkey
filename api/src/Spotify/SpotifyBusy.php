<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Shared\Application\SourceBusy;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Spotify's "not now": a 429 (rate limited) or a 5xx, with the wait it names in Retry-After. */
final class SpotifyBusy
{
    /**
     * @param \DateTimeImmutable $now when the answer came: with a Retry-After, SourceBusy::$retryAt is that much later
     *
     * @throws SourceBusy when the status says so
     */
    public static function check(int $status, ResponseInterface $response, string $what, \DateTimeImmutable $now): void
    {
        if (self::isBusy($status)) {
            $retryAfter = self::retryAfter($response);
            $wait = null === $retryAfter ? 1 : max(1, $retryAfter);

            throw new SourceBusy($wait, \sprintf('Spotify answered %s with %d.', $what, $status),
                retryAt: null === $retryAfter ? null : $now->modify(\sprintf('+%d seconds', $wait)));
        }
    }

    public static function isBusy(int $status): bool
    {
        return 429 === $status || $status >= 500;
    }

    /** The seconds of the Retry-After header; null without one, or when it is a date (Spotify sends seconds). */
    public static function retryAfter(ResponseInterface $response): ?int
    {
        $value = $response->getHeaders(false)['retry-after'][0] ?? '';

        return ctype_digit($value) ? (int) $value : null;
    }
}
