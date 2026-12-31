<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Shared\Application\SourceBusy;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Spotify's "not now": a 429 (rate limited) or a 5xx, with the wait it names in Retry-After. A 429 that names none (no
 * header, 0, or a date) waits RATE_LIMIT_WINDOW: Spotify's rate limit is a rolling 30-second window.
 */
final class SpotifyBusy
{
    public const int RATE_LIMIT_WINDOW = 30;

    /**
     * @param \DateTimeImmutable $now when the answer came: SourceBusy::$retryAt is the wait later, when there is one
     *
     * @throws SourceBusy when the status says so
     */
    public static function check(int $status, ResponseInterface $response, string $what, \DateTimeImmutable $now): void
    {
        if (!self::isBusy($status)) {
            return;
        }
        $retryAfter = self::retryAfter($response);
        $wait = 429 === $status ? self::rateLimitWait($response)[0] : (null === $retryAfter ? null : max(1, $retryAfter));

        throw new SourceBusy($wait ?? 1, \sprintf('Spotify answered %s with %d.', $what, $status),
            retryAt: null === $wait ? null : self::momentAfter($now, $wait));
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

    /**
     * How long a 429 asks Flowkey to wait: its Retry-After, or RATE_LIMIT_WINDOW when it names no wait.
     *
     * @return array{int, bool} the seconds, and whether they are the default
     */
    public static function rateLimitWait(ResponseInterface $response): array
    {
        $retryAfter = self::retryAfter($response);

        return null !== $retryAfter && $retryAfter > 0 ? [$retryAfter, false] : [self::RATE_LIMIT_WINDOW, true];
    }

    /** $seconds after $now, rounded up to a whole second: a moment named to the DJ or stored is never early. */
    public static function momentAfter(\DateTimeImmutable $now, int $seconds): \DateTimeImmutable
    {
        $whole = '000000' === $now->format('u') ? $now->getTimestamp() : $now->getTimestamp() + 1;

        return new \DateTimeImmutable('@'.($whole + $seconds))->setTimezone($now->getTimezone());
    }
}
