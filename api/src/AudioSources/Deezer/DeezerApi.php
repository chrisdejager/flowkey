<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

use App\Shared\Infrastructure\CallPacer;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Deezer's public API, without a key: a track by its ISRC, and the bytes of its 30-second preview, kept in memory only
 * (one-way door 12). Every call waits for the interval since the one before (CallPacer, DEEZER_CALL_INTERVAL_MS: 200,
 * half of Deezer's about 50 requests per 5 seconds; Chris, 2026-12-29: do not hammer their servers), so a track takes
 * two calls 200 ms apart. Anything but a usable answer is DeezerUnavailable, and a refusal is logged whole
 * (`deezer.refused`: URL, status, headers and body), to see exactly what Deezer sends when it blocks. Nothing outside
 * App\AudioSources\Deezer knows a Deezer URL or JSON shape.
 */
final readonly class DeezerApi
{
    private const string BASE = 'https://api.deezer.com/';
    /** Deezer's error code for "no data": it does not know the ISRC. Every other error object is a refusal. */
    private const int NO_DATA = 800;
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private HttpClientInterface $http, private CallPacer $pacer, private LoggerInterface $logger)
    {
    }

    /**
     * Null when Deezer does not know the ISRC, or has no preview for it.
     *
     * @throws DeezerUnavailable
     */
    public function byIsrc(string $isrc): ?DeezerTrack
    {
        $url = self::BASE.'track/isrc:'.rawurlencode(strtoupper($isrc));
        [$response, $body] = $this->get($url);
        $track = json_decode($body, true);
        if (!\is_array($track)) {
            throw $this->refused($url, $response, $body);
        }
        if (\is_array($track['error'] ?? null)) {
            return self::NO_DATA === ($track['error']['code'] ?? null) ? null : throw $this->refused($url, $response, $body);
        }
        if (!\is_int($track['id'] ?? null)) {
            throw $this->refused($url, $response, $body);
        }
        $preview = $track['preview'] ?? null;

        return \is_string($preview) && '' !== $preview ? new DeezerTrack($track['id'], $preview) : null;
    }

    /**
     * The preview's MP3, as bytes: for the analyser, never written anywhere.
     *
     * @throws DeezerUnavailable
     */
    public function preview(DeezerTrack $track): string
    {
        return $this->get($track->preview)[1];
    }

    /**
     * @return array{ResponseInterface, string} an answer with status 200, and its body
     *
     * @throws DeezerUnavailable
     */
    private function get(string $url): array
    {
        $this->pacer->pace();
        try {
            $response = $this->http->request('GET', $url, ['timeout' => self::TIMEOUT_SECONDS]);
            $body = $response->getContent(false);

            return 200 === $response->getStatusCode() ? [$response, $body] : throw $this->refused($url, $response, $body);
        } catch (ExceptionInterface $failed) {
            throw new DeezerUnavailable(\sprintf('Deezer did not answer %s: %s', $url, $failed->getMessage()), previous: $failed);
        }
    }

    private function refused(string $url, ResponseInterface $response, string $body): DeezerUnavailable
    {
        $this->logger->warning('deezer.refused', ['url' => $url, 'status' => $response->getStatusCode(), 'headers' => $response->getHeaders(false), 'body' => $body]);

        return new DeezerUnavailable(\sprintf('Deezer refused %s with %d.', $url, $response->getStatusCode()));
    }
}
