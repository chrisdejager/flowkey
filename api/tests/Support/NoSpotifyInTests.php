<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The HTTP transport of the test container (framework.http_client.mock_response_factory): any request through
 * Symfony's HTTP client fails the test, so no test can reach Spotify by accident.
 */
final class NoSpotifyInTests
{
    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        throw new \LogicException(\sprintf('Tests never call Spotify or any other host: %s %s.', $method, $url));
    }
}
