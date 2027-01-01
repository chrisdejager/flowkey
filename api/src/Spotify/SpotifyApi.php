<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Account\Application\AccessTokens;
use App\Account\Domain\AccessToken;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallBudget;
use App\Shared\Infrastructure\CallPacer;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Spotify's Web API on behalf of the acting user: the DJ's access token as the bearer (AccessTokens refreshes it when
 * it has expired), every page of a list over its `next` links, a log line per call (SpotifyCallLog). A 429 or 5xx is
 * SourceBusy with Spotify's Retry-After; a 429 blocks every call until then (or for 30 s when it names no wait:
 * SpotifyBlock), in every process, so a call during the block (the DJ's token's refresh included) is SourceBusy without
 * going to Spotify. A 401 refreshes the DJ's token once (AccessTokens::refreshedAfter) and sends the
 * call again; a refused refresh or a second 401 is LoginNoLongerAccepted: Spotify no longer accepts the DJ's login (the
 * DJ removed Flowkey's access in the DJ's account), so the DJ has to log in again. Another refusal is SpotifyRefused.
 * Every request waits for the interval since the one before (CallPacer: SPOTIFY_CALL_INTERVAL_MS, on the worker only),
 * so a library read never sends its calls back to back; a call the block holds back waits for nothing, and a call that
 * waited is checked against the block again. Every request sent counts for 24 hours (CallBudget, Spotify's quota is per
 * day): a library read's call is not sent while those reach the reads' ceiling (ReadBudgetUsed, checked after the block,
 * before the DJ's token), their own calls always are. Of a paged list only the first page is checked: refused part-way,
 * a read would start the list again from its first page on every try and use up the room it got.
 */
final readonly class SpotifyApi
{
    /** Where every call goes, `next` links included: the DJ's token is sent nowhere else. */
    public const string BASE = 'https://api.spotify.com/v1/';

    /** Where a PUT with `uris` adds to what the DJ saved: no playlist's items. */
    public const string LIBRARY = 'me/library';

    /** The body of the one PUT a playlist gets. */
    private const array MOVE = ['range_start', 'insert_before', 'range_length'];

    public function __construct(
        private HttpClientInterface $spotifyApi,
        private AccessTokens $tokens,
        private SpotifyCallLog $log,
        private SpotifyBlock $block,
        private CallPacer $pacer,
        private CallBudget $budget,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param string               $path  relative to https://api.spotify.com/v1/ (no leading slash), or a `next` link
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed> empty for an answer without a body (the DJ's player answers 204 when nothing plays)
     *
     * @throws SourceBusy     ReadBudgetUsed too, for a library read's call at the ceiling
     * @throws SpotifyRefused
     * @throws NotLoggedIn
     */
    public function get(string $path, array $query = []): array
    {
        $body = $this->respond('GET', $path, ['query' => $query], true)->getContent();

        return '' === $body ? [] : SpotifyJson::decode($body);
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
        return $this->call($method, $path, ['json' => $json], true);
    }

    /**
     * A player command (SpotifyPlayer) or a like: Spotify answers it without a body, so nothing is read. Without $json the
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
        $this->respond('PUT', $path, ['query' => $query] + (null === $json ? ['body' => '', 'headers' => ['Content-Length' => '0']] : ['json' => $json]), true);
    }

    /**
     * Every entry of a paged list, page after page over its `next` links; an empty (null) entry is kept: in a playlist it
     * still takes a position.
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
        $checkBudget = true;
        while (null !== $next) {
            $page = $this->call('GET', $next, ['query' => $query], $checkBudget);
            $checkBudget = false;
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
    private function call(string $method, string $path, array $options, bool $checkBudget): array
    {
        return SpotifyJson::decode($this->respond($method, $path, $options, $checkBudget)->getContent());
    }

    /**
     * @param array<string, mixed> $options
     * @param bool                 $checkBudget false for the further pages of a list: a list a read started finishes
     */
    private function respond(string $method, string $path, array $options, bool $checkBudget): ResponseInterface
    {
        self::assertReplacesNoPlaylist($method, $path, $options);
        $call = $method.' '.SpotifyCallLog::pathOf(str_starts_with($path, self::BASE) ? $path : self::BASE.$path);
        $this->block->check($call);
        if ($checkBudget) {
            $this->budget->check($call);
        }
        $token = $this->tokens->current();
        $response = $this->requestWith($method, $path, $options, $token, $call);
        if (401 === $response->getStatusCode()) {
            // Spotify can reject a token before it expires; a refresh tells whether it still accepts the DJ's login. A
            // 401 applied nothing, so a change is safe to send once more.
            $response = $this->requestWith($method, $path, $options, $this->tokens->refreshedAfter($token), $call);
        }
        $status = $response->getStatusCode();
        SpotifyBusy::check($status, $response, $method.' '.SpotifyCallLog::path($response), $this->clock->now());
        if ($status >= 300) {
            $refused = new SpotifyRefused($status, $method, SpotifyCallLog::path($response), SpotifyJson::errorReason($response->getContent(false)));
            throw 401 === $status ? new LoginNoLongerAccepted('Spotify refused their access token again after its refresh: the DJ has to log in again.', $refused) : $refused;
        }

        return $response;
    }

    /** @param array<string, mixed> $options */
    private function requestWith(string $method, string $path, array $options, AccessToken $token, string $call): ResponseInterface
    {
        if ($this->pacer->pace()) {
            // Another process (php next to the worker) may have met a 429 while this one waited.
            $this->block->check($call);
        }
        $startedAt = $this->log->start();
        $response = $this->spotifyApi->request($method, $path, $options + ['auth_bearer' => $token->value]);
        $this->log->answered($method, $response, $startedAt);
        $this->budget->called();
        $this->block->answered($response);

        return $response;
    }

    /**
     * A PUT to a playlist's items replaces them all when it holds `uris`, in the body or the query: the DJ's set and
     * its transitions would be gone. So outside the DJ's player and their library (LIBRARY, which
     * only adds) only the exact body of a move (SpotifyMusicSource::move) goes out.
     *
     * @param array<string, mixed> $options
     */
    private static function assertReplacesNoPlaylist(string $method, string $path, array $options): void
    {
        if ('PUT' !== $method || self::LIBRARY === $path || 1 === preg_match('~^me/player(/|$)~', $path)) {
            return;
        }
        $body = $options['json'] ?? null;
        if (!\is_array($body) || self::MOVE !== array_keys($body) || [] !== ($options['query'] ?? [])) {
            throw new \LogicException('A PUT to a playlist only moves one entry: anything else could replace every track in it.');
        }
    }
}
