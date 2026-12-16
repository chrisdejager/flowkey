<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Account\Application\AccessTokens;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\SourceBusy;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Spotify's Web API on behalf of the acting user: her access token as the bearer (AccessTokens refreshes it when it
 * has expired), every page of a list over its `next` links, a log line per call (SpotifyCallLog). A 429 or 5xx is
 * SourceBusy with Spotify's Retry-After; a 401 is NotLoggedIn: Spotify no longer accepts her token (she removed
 * Flowkey's access in her account), so she has to log in again; another refusal is SpotifyRefused with its status.
 */
final readonly class SpotifyApi
{
    /** Where every call goes, `next` links included: her token is sent nowhere else. */
    public const string BASE = 'https://api.spotify.com/v1/';

    public function __construct(private HttpClientInterface $spotifyApi, private AccessTokens $tokens, private SpotifyCallLog $log)
    {
    }

    /**
     * @param string               $path  relative to https://api.spotify.com/v1/ (no leading slash), or a `next` link
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     *
     * @throws SourceBusy
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function get(string $path, array $query = []): array
    {
        return $this->call('GET', $path, ['query' => $query]);
    }

    /**
     * A change: $json as the body, Spotify's answer (a change answers with the playlist's new snapshot id).
     *
     * @param 'POST'|'PUT'|'DELETE' $method
     * @param array<string, mixed>  $json
     *
     * @return array<string, mixed>
     *
     * @throws SourceBusy
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function send(string $method, string $path, array $json): array
    {
        return $this->call($method, $path, ['json' => $json]);
    }

    /**
     * A player command (SpotifyPlayer): Spotify answers it with 204 and no body, so nothing is read. Without $json the
     * body is empty with its length stated: Spotify has answered 411 Length Required to a PUT without one.
     *
     * @param array<string, mixed>      $query
     * @param array<string, mixed>|null $json
     *
     * @throws SourceBusy
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function put(string $path, array $query = [], ?array $json = null): void
    {
        $this->respond('PUT', $path, ['query' => $query] + (null === $json ? ['body' => '', 'headers' => ['Content-Length' => '0']] : ['json' => $json]));
    }

    /**
     * Every item of a paged list, page after page; an empty (null) entry is left out.
     *
     * @param array<string, mixed> $query
     *
     * @return \Generator<int, array<string, mixed>>
     *
     * @throws SourceBusy
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function pages(string $path, array $query = []): \Generator
    {
        foreach ($this->entries($path, $query) as $entry) {
            if (null !== $entry) {
                yield $entry;
            }
        }
    }

    /**
     * As pages, with an empty (null) entry kept: in a playlist it still takes a position.
     *
     * @param array<string, mixed> $query
     *
     * @return \Generator<int, array<string, mixed>|null>
     *
     * @throws SourceBusy
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function entries(string $path, array $query = []): \Generator
    {
        $next = $path;
        while (null !== $next) {
            $page = $this->get($next, $query);
            foreach (SpotifyJson::entriesIn($page, 'items') as $entry) {
                yield $entry;
            }
            $next = SpotifyJson::optionalString($page, 'next');
            if (null !== $next && !str_starts_with($next, self::BASE)) {
                throw new UnexpectedSpotifyAnswer(\sprintf('Spotify\'s next link leaves %s.', self::BASE));
            }
            $query = [];
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $options): array
    {
        return SpotifyJson::decode($this->respond($method, $path, $options)->getContent());
    }

    /** @param array<string, mixed> $options */
    private function respond(string $method, string $path, array $options): ResponseInterface
    {
        $startedAt = $this->log->start();
        $response = $this->spotifyApi->request($method, $path, $options + ['auth_bearer' => $this->tokens->current()->value]);
        $status = $this->log->answered($method, $response, $startedAt);
        SpotifyBusy::check($status, $response, $method.' '.SpotifyCallLog::path($response));
        if ($status >= 300) {
            $refused = new SpotifyRefused($status, $method, SpotifyCallLog::path($response), SpotifyJson::errorReason($response->getContent(false)));
            throw 401 === $status ? new NotLoggedIn('Spotify no longer accepts her access token: she has to log in again.', $refused) : $refused;
        }

        return $response;
    }
}
