<?php

declare(strict_types=1);

namespace App\Spotify;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * One log line per call to Spotify: method, path with its ids and query, status and duration. Never a token, a
 * title or a name: those travel in headers and bodies, which are not logged.
 */
final readonly class SpotifyCallLog
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    /** @return int the status */
    public function answered(string $method, ResponseInterface $response, float $startedAt): int
    {
        $status = $response->getStatusCode();
        $this->logger->info('spotify.call', [
            'method' => $method,
            'path' => self::path($response),
            'status' => $status,
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1e6),
        ]);

        return $status;
    }

    public static function path(ResponseInterface $response): string
    {
        $url = $response->getInfo('url');
        $parts = parse_url(\is_string($url) ? $url : '');
        $query = $parts['query'] ?? null;

        return ($parts['path'] ?? '').(null === $query ? '' : '?'.$query);
    }
}
