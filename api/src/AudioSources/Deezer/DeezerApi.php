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
 * Deezer's public API, without a key: a track by its ISRC, tracks by artist and title, and the bytes of a track's
 * 30-second preview, kept in memory only (one-way door 12). Every call waits for the interval since the one before
 * (CallPacer, DEEZER_CALL_INTERVAL_MS: 200, half of Deezer's about 50 requests per 5 seconds; Chris, 2026-12-29: do not
 * hammer their servers), so a track takes two calls 200 ms apart, or three when it is searched for.
 *
 * Anything but a usable answer is DeezerUnavailable until the moment Deezer's Retry-After names (RetryAfter: else a
 * minute from now), whichever call it was (refused(), answer()). Two refusals are about this one track, not about Deezer:
 * a preview refused with a 4xx other than 429 (gone, or its link refused) is no preview, and a search whose query Deezer
 * rejects has no hits. Every refusal is logged whole (`deezer.refused`: URL, status, headers and body, audio left out),
 * to see exactly what Deezer sends when it blocks. Nothing outside App\AudioSources\Deezer knows a Deezer URL or JSON
 * shape.
 */
final readonly class DeezerApi
{
    private const string BASE = 'https://api.deezer.com/';
    /** Deezer's error code for "no data": it does not know what was asked for. Every other error object is a refusal. */
    private const int NO_DATA = 800;
    /** Deezer's error codes about the query itself: a wrong parameter, a missing one, an invalid query. */
    private const array QUERY_REJECTED = [500, 501, 600];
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

        return self::track($this->json('track/isrc:'.$code, static fn (array $answer): bool => \is_int($answer['id'] ?? null)));
    }

    /**
     * The tracks with a preview that Deezer finds for this artist and title, in its own order. Its search is loose, so
     * whether a hit is the track asked for is up to the caller (DeezerPreviewFinder). None when there is no artist or
     * title to search by, or when Deezer rejects this query: that is about this track, and the same query again would
     * stop the lookup of every other one.
     *
     * @return list<DeezerTrack>
     *
     * @throws DeezerUnavailable
     */
    public function search(string $artist, string $title): array
    {
        [$artist, $title] = [self::field($artist), self::field($title)];
        if ('' === $artist || '' === $title) {
            return [];
        }
        $query = \sprintf('artist:"%s" track:"%s"', $artist, $title);
        $answer = $this->json('search?q='.rawurlencode($query), static fn (array $answer): bool => \is_array($answer['data'] ?? null), search: true);
        $hits = $answer['data'] ?? [];

        return \is_array($hits) ? array_values(array_filter(array_map(self::track(...), $hits))) : [];
    }

    /** Deezer documents no way to escape a quote inside a field of its query, so what could end the field is a space. */
    private static function field(string $value): string
    {
        return trim(str_replace(['"', '\\'], ' ', $value));
    }

    /** Null when it is no track, or one without a preview. */
    private static function track(mixed $track): ?DeezerTrack
    {
        if (!\is_array($track) || !\is_int($track['id'] ?? null) || !\is_string($track['preview'] ?? null) || '' === $track['preview']) {
            return null;
        }
        $artist = \is_array($track['artist'] ?? null) ? $track['artist']['name'] ?? null : null;
        $seconds = $track['duration'] ?? null;
        $title = $track['title'] ?? null;

        return new DeezerTrack($track['id'], $track['preview'], \is_string($artist) ? [$artist] : [], \is_int($seconds) ? $seconds * 1000 : null,
            \is_string($title) ? $title : null);
    }

    /**
     * Deezer's answer to a GET; null when it has no data. Anything but a usable answer is a refusal, always
     * logged; for a search one about the query itself is null too.
     *
     * @param \Closure(array<mixed>): bool $usable
     *
     * @return array<mixed>|null
     *
     * @throws DeezerUnavailable
     */
    private function json(string $path, \Closure $usable, bool $search = false): ?array
    {
        $url = self::BASE.$path;
        [$response, $body] = $this->answer($url);
        $status = $response->getStatusCode();
        $answer = json_decode($body, true);
        $code = self::errorCode($answer);
        if (200 === $status && self::NO_DATA === $code) {
            return null;
        }
        if (200 === $status && \is_array($answer) && null === $code && $usable($answer)) {
            return $answer;
        }
        $refusal = $this->refused($url, $response, $body);

        return $search && self::isAboutTheQuery($status, $code) ? null : throw $refusal;
    }

    /** Null when the answer holds no error object; 'none' for one without a code. */
    private static function errorCode(mixed $answer): mixed
    {
        return \is_array($answer) && \is_array($answer['error'] ?? null) ? $answer['error']['code'] ?? 'none' : null;
    }

    /**
     * Whether Deezer rejects this one query, by its error code or else by a 4xx. Never when it is busy (429, 5xx) or
     * does not let us in (401, 403: a block of our address, which must not mark a track not found for good, door 13).
     */
    private static function isAboutTheQuery(int $status, mixed $code): bool
    {
        if ($status >= 500 || \in_array($status, [401, 403, 429], true)) {
            return false;
        }

        return null === $code ? $status >= 400 : \in_array($code, [self::NO_DATA, ...self::QUERY_REJECTED], true);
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
