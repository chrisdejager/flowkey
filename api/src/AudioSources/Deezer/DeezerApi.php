<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

use App\Shared\Infrastructure\CallPacer;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Deezer's public API, without a key: a track by its ISRC, and the bytes of its 30-second preview, kept in memory only
 * (one-way door 12). Every call waits for the interval since the one before (CallPacer, DEEZER_CALL_INTERVAL_MS: 200,
 * half of Deezer's about 50 requests per 5 seconds; Chris, 2026-12-29: do not hammer their servers), so a track takes
 * two calls 200 ms apart. Anything but a usable answer is DeezerUnavailable until the moment Deezer's Retry-After names
 * (RetryAfter: else a minute from now), whichever call it was (refused(), answer()), but for a preview refused with a 4xx
 * other than 429: that is this track's preview (gone, or its link refused), not Deezer being down, so it is no
 * preview. Every refusal is logged whole (`deezer.refused`: URL, status, headers and body, audio left out), to see
 * exactly what Deezer sends when it blocks. Nothing outside App\AudioSources\Deezer knows a Deezer URL or JSON shape.
 */
final readonly class DeezerApi
{
    private const string BASE = 'https://api.deezer.com/';
    /** Deezer's error code for "no data": it does not know the ISRC. Every other error object is a refusal. */
    private const int NO_DATA = 800;
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(private HttpClientInterface $http, private CallPacer $pacer, private ClockInterface $clock, private LoggerInterface $logger)
    {
    }

    /**
     * Null when Deezer does not know the ISRC, or has no preview for it. Separators and blanks in the code are left out
     * (GB-DUW-00-00059), as Deezer knows it without them. What is then no ISRC (12 letters and digits) is not asked:
     * Deezer refuses some of those URLs (403, 404), which would hold up the lookup on this one track for ever.
     *
     * @throws DeezerUnavailable
     */
    public function byIsrc(string $isrc): ?DeezerTrack
    {
        $code = strtoupper(preg_replace('/[^a-z0-9]/i', '', $isrc) ?? '');
        if (12 !== \strlen($code)) {
            return null;
        }
        $url = self::BASE.'track/isrc:'.$code;
        [$response, $body] = $this->answer($url);
        $track = 200 === $response->getStatusCode() ? json_decode($body, true) : null;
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
     * The preview's MP3, as bytes: for the analyser, never written anywhere. The response is buffered in memory, not
     * in HttpClient's php://temp, which spills to a file above 2 MB (one-way door 12). Null when Deezer refuses this
     * track's preview (a 4xx other than 429).
     *
     * @throws DeezerUnavailable
     */
    public function preview(DeezerTrack $track): ?string
    {
        $memory = fopen('php://memory', 'w+');
        \assert(false !== $memory);
        [$response, $body] = $this->answer($track->preview, ['buffer' => $memory]);
        $status = $response->getStatusCode();
        if (200 === $status) {
            return $body;
        }
        $refusal = $this->refused($track->preview, $response, $body);

        return $status >= 400 && $status < 500 && 429 !== $status ? null : throw $refusal;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array{ResponseInterface, string} whatever Deezer answered, and its body
     *
     * @throws DeezerUnavailable when it does not answer
     */
    private function answer(string $url, array $options = []): array
    {
        $this->pacer->pace();
        try {
            $response = $this->http->request('GET', $url, ['timeout' => self::TIMEOUT_SECONDS] + $options);

            return [$response, $response->getContent(false)];
        } catch (ExceptionInterface $failed) {
            throw new DeezerUnavailable(\sprintf('Deezer did not answer %s: %s', $url, $failed->getMessage()), false, RetryAfter::moment('', $this->clock->now()), $failed);
        }
    }

    private function refused(string $url, ResponseInterface $response, string $body): DeezerUnavailable
    {
        $status = $response->getStatusCode();
        $headers = $response->getHeaders(false);
        $type = $headers['content-type'][0] ?? '';
        $this->logger->warning('deezer.refused', ['url' => $url, 'status' => $status, 'headers' => $headers,
            'body' => str_starts_with($type, 'audio/') ? \sprintf('(%s, %d bytes, left out)', $type, \strlen($body)) : $body]);

        return new DeezerUnavailable(\sprintf('Deezer refused %s with %d.', $url, $status), $status < 500,
            RetryAfter::moment($headers['retry-after'][0] ?? '', $this->clock->now()));
    }
}
