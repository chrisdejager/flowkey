<?php

declare(strict_types=1);

namespace App\Spotify;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * One log line per call to Spotify: method, path with its ids and query, status, duration, on a refusal Spotify's
 * reason code when it names one, and on a 429 or 5xx the seconds of its Retry-After (`retry_after`) when it sends one.
 * Never a token, a title or a name: those travel in headers and bodies, which are not logged.
 */
final readonly class SpotifyCallLog
{
    public function __construct(private LoggerInterface $logger, private ClockInterface $clock)
    {
    }

    /** When a call starts, for its duration in answered(). */
    public function start(): int
    {
        return $this->microseconds();
    }

    /** @return int the status */
    public function answered(string $method, ResponseInterface $response, int $startedAt): int
    {
        $status = $response->getStatusCode();
        $reason = $status >= 400 ? SpotifyJson::errorReason($response->getContent(false)) : null;
        $retryAfter = SpotifyBusy::isBusy($status) ? SpotifyBusy::retryAfter($response) : null;
        $this->logger->info('spotify.call', [
            'method' => $method,
            'path' => self::path($response),
            'status' => $status,
            'duration_ms' => intdiv($this->microseconds() - $startedAt, 1000),
        ] + (null === $reason ? [] : ['reason' => $reason]) + (null === $retryAfter ? [] : ['retry_after' => $retryAfter]));

        return $status;
    }

    public static function path(ResponseInterface $response): string
    {
        $url = $response->getInfo('url');

        return self::pathOf(\is_string($url) ? $url : '');
    }

    /** The path and query of a URL, as the log shows them: /v1/me/playlists?limit=50. */
    public static function pathOf(string $url): string
    {
        $parts = parse_url($url);
        $query = $parts['query'] ?? null;

        return ($parts['path'] ?? '').(null === $query ? '' : '?'.$query);
    }

    private function microseconds(): int
    {
        return (int) $this->clock->now()->format('Uu');
    }
}
