<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Account\Application\Port\LoginRefused;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\ReadBudgetUsed;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallPacer;
use App\Spotify\SpotifyApi;
use App\Spotify\SpotifyBlock;
use App\Spotify\SpotifyRefused;
use App\Spotify\UnexpectedSpotifyAnswer;
use App\Tests\Support\InMemorySourceAccounts;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\SleepingClock;
use App\Tests\Support\SpotifyTesting;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpotifyApiTest extends TestCase
{
    #[Test]
    public function a_call_carries_the_djs_access_token_and_the_query(): void
    {
        $requests = [];
        $api = SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, SpotifyTesting::authorization($options)];

            return SpotifyTesting::json('me');
        });

        $me = $api->get('me', ['market' => 'from_token']);

        self::assertSame('dj-spotify-id', $me['id']);
        self::assertSame([['GET', 'https://api.spotify.com/v1/me?market=from_token', 'Authorization: Bearer '.SpotifyTesting::DJ_TOKEN]], $requests);
    }

    #[Test]
    public function a_get_answered_without_a_body_is_empty(): void
    {
        $api = SpotifyTesting::api([new MockResponse('', ['http_code' => 204]), new MockResponse('', ['http_code' => 200])]);

        self::assertSame([], $api->get('me/player'), 'Spotify answers 204 when nothing plays');
        self::assertSame([], $api->get('me/player'));
    }

    #[Test]
    public function a_get_answered_with_something_that_is_not_json_is_unexpected(): void
    {
        $api = SpotifyTesting::api([new MockResponse(' ', ['http_code' => 200])]);

        $this->expectException(UnexpectedSpotifyAnswer::class);

        $api->get('me/player');
    }

    #[Test]
    public function entries_follow_the_next_links_until_there_is_none_and_keep_an_empty_entry(): void
    {
        $urls = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return 1 === \count($urls)
                ? SpotifyTesting::json(['items' => [['id' => 'a'], null], 'next' => 'https://api.spotify.com/v1/x?offset=2&limit=2'])
                : SpotifyTesting::json(['items' => [['id' => 'b']], 'next' => null]);
        });

        self::assertSame([['id' => 'a'], null, ['id' => 'b']], iterator_to_array($api->entries('x', ['limit' => 2]), false));
        self::assertSame(['https://api.spotify.com/v1/x?limit=2', 'https://api.spotify.com/v1/x?offset=2&limit=2'], $urls);
    }

    /** @return iterable<string, array{string}> */
    public static function foreignNextLinks(): iterable
    {
        yield 'another host' => ['https://evil.example/v1/me/playlists?offset=50'];
        yield 'a host that only starts like Spotify\'s' => ['https://api.spotify.com.evil.example/v1/me/playlists'];
        yield 'plain http' => ['http://api.spotify.com/v1/me/playlists?offset=50'];
        yield 'outside the Web API' => ['https://api.spotify.com/v2/me/playlists'];
    }

    #[Test]
    #[DataProvider('foreignNextLinks')]
    public function a_next_link_off_the_web_api_is_refused_before_the_djs_token_goes_there(string $next): void
    {
        $urls = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$urls, $next): MockResponse {
            $urls[] = $url;

            return SpotifyTesting::json(['items' => [['id' => 'p1']], 'next' => $next]);
        });

        try {
            iterator_to_array($api->entries('me/playlists'));
            self::fail('A foreign next link should be refused.');
        } catch (UnexpectedSpotifyAnswer $e) {
            self::assertSame('Spotify\'s next link leaves https://api.spotify.com/v1/.', $e->getMessage());
            self::assertSame(['https://api.spotify.com/v1/me/playlists'], $urls);
        }
    }

    #[Test]
    public function every_call_is_logged_without_the_token_or_the_answer(): void
    {
        $log = new TestHandler();
        $clock = new MockClock('2026-12-15T10:00:00.250000+00:00');
        $api = SpotifyTesting::api(static function () use ($clock): MockResponse {
            $clock->sleep(2.5);

            return SpotifyTesting::json('me');
        }, $log, $clock);

        $api->get('me', ['limit' => 1]);

        self::assertCount(1, $log->getRecords());
        $record = $log->getRecords()[0];
        self::assertSame('spotify.call', $record->message);
        self::assertSame(['method' => 'GET', 'path' => '/v1/me?limit=1', 'status' => 200, 'duration_ms' => 2500], $record->context);
        self::assertStringNotContainsString(SpotifyTesting::DJ_TOKEN, json_encode($record->toArray(), \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('DJ', json_encode($record->context, \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{int, array<string, string>, int, string|null}> */
    public static function busy(): iterable
    {
        yield 'rate limited' => [429, ['retry-after' => '7'], 7, '2026-12-15T10:00:07+00:00'];
        yield 'rate limited without a wait: Spotify\'s 30-second window' => [429, [], 30, '2026-12-15T10:00:30+00:00'];
        yield 'rate limited with no wait at all' => [429, ['retry-after' => '0'], 30, '2026-12-15T10:00:30+00:00'];
        yield 'rate limited with a date' => [429, ['retry-after' => 'Wed, 21 Oct 2026 07:28:00 GMT'], 30, '2026-12-15T10:00:30+00:00'];
        yield 'a server error with no wait at all' => [502, ['retry-after' => '0'], 1, '2026-12-15T10:00:01+00:00'];
        yield 'a server error' => [500, [], 1, null];
        yield 'unavailable' => [503, ['retry-after' => '30'], 30, '2026-12-15T10:00:30+00:00'];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('busy')]
    public function a_rate_limit_or_a_server_error_is_source_busy_with_the_wait(int $status, array $headers, int $wait, ?string $retryAt): void
    {
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json(['error' => ['status' => $status]], $status, $headers)], $log);

        try {
            $api->get('me/playlists');
            self::fail('A busy Spotify should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame($wait, $busy->retryAfterSeconds);
            self::assertSame($retryAt, $busy->retryAt?->format(\DATE_ATOM));
            self::assertSame(\sprintf('Spotify answered GET /v1/me/playlists with %d.', $status), $busy->getMessage());
            self::assertSame($status, $log->getRecords()[0]->context['status']);
        }
    }

    /** @return iterable<string, array{int, array<string, string>, array<string, int>}> */
    public static function retryAfterLogged(): iterable
    {
        yield 'a rate limit' => [429, ['retry-after' => '3600'], ['retry_after' => 3600]];
        yield 'a rate limit with no wait at all' => [429, ['retry-after' => '0'], ['retry_after' => 0]];
        yield 'a rate limit without the header' => [429, [], []];
        yield 'a server error with the header' => [503, ['retry-after' => '30'], ['retry_after' => 30]];
        yield 'a server error without it' => [502, [], []];
        yield 'a refusal with the header' => [404, ['retry-after' => '30'], []];
        yield 'a wait as a date' => [429, ['retry-after' => 'Wed, 21 Oct 2026 07:28:00 GMT'], []];
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, int>    $logged
     */
    #[Test]
    #[DataProvider('retryAfterLogged')]
    public function the_call_line_of_a_rate_limit_or_a_server_error_has_spotifys_retry_after(int $status, array $headers, array $logged): void
    {
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json([], $status, $headers)], $log);

        try {
            $api->get('me/playlists');
        } catch (SourceBusy|SpotifyRefused) {
        }

        self::assertSame(['method' => 'GET', 'path' => '/v1/me/playlists', 'status' => $status, 'duration_ms' => 0] + $logged, $log->getRecords()[0]->context);
    }

    #[Test]
    public function after_a_429_with_a_retry_after_no_call_goes_to_spotify_until_that_moment(): void
    {
        $clock = new MockClock('2026-12-19T12:14:56+00:00');
        $blocks = new ArrayAdapter(clock: $clock);
        $sent = [];
        $answer = static function (string $method, string $url) use (&$sent): MockResponse {
            $sent[] = $method.' '.$url;

            return 1 === \count($sent) ? SpotifyTesting::json(['error' => ['status' => 429, 'reason' => 'QUOTA_EXCEEDED']], 429, ['retry-after' => '3600']) : SpotifyTesting::json('me');
        };
        try {
            SpotifyTesting::api($answer, clock: $clock, blocks: $blocks)->get('me/playlists');
        } catch (SourceBusy) {
        }
        $clock->sleep(1200);

        // Another process (the php container next to the worker) shares the pool.
        $other = SpotifyTesting::api($answer, clock: $clock, blocks: $blocks);
        foreach ([static fn () => $other->get('me'), static fn () => $other->send('POST', 'playlists/p1/items', []), static fn () => $other->put('me/player/pause')] as $call) {
            try {
                $call();
                self::fail('A call during the block should be SourceBusy.');
            } catch (SourceBusy $busy) {
                self::assertSame(2400, $busy->retryAfterSeconds);
                self::assertSame('2026-12-19T13:14:56+00:00', $busy->retryAt?->format(\DATE_ATOM));
            }
        }
        self::assertSame(['GET https://api.spotify.com/v1/me/playlists'], $sent);

        $clock->sleep(2400);
        self::assertSame('dj-spotify-id', $other->get('me')['id']);
    }

    #[Test]
    public function every_request_sent_counts_in_the_window_the_retry_after_a_401_too_but_no_call_the_block_holds_back(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $answers = [
            SpotifyTesting::json(['items' => [], 'next' => SpotifyTesting::API.'me/tracks?offset=50']),
            SpotifyTesting::json(['items' => [], 'next' => null]),
            SpotifyTesting::json([], 401),
            SpotifyTesting::json('me'),
            SpotifyTesting::json([], 429, ['retry-after' => '60']),
        ];
        $api = SpotifyTesting::api($answers, clock: $clock, tokens: SpotifyTesting::accessTokens('fake-refresh:dj'), budget: SpotifyTesting::budget($calls, $clock));

        iterator_to_array($api->entries('me/tracks'));
        $api->get('me');
        foreach ([1, 2] as $attempt) {
            try {
                $api->put('me/player/pause');
                self::fail(\sprintf('Call %d should be SourceBusy.', $attempt));
            } catch (SourceBusy) {
            }
        }

        self::assertCount(5, $calls->calls, 'two pages, a 401 and its retry, the 429; not the call the block held back');
    }

    #[Test]
    public function a_library_read_s_call_goes_under_the_ceiling_and_at_it_waits_without_a_request(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $sent = 0;
        $api = SpotifyTesting::api(static function () use (&$sent): MockResponse {
            ++$sent;

            return SpotifyTesting::json('me');
        }, clock: $clock, budget: SpotifyTesting::budget($calls, $clock, libraryRead: true, ceiling: 2));
        $api->get('me');
        $clock->sleep(60);
        $api->get('me');

        try {
            $api->get('me/playlists');
            self::fail('A read at the ceiling should wait.');
        } catch (ReadBudgetUsed $used) {
            self::assertSame('2026-12-16T10:00:00+00:00', $used->retryAt?->format(\DATE_ATOM), 'when the first call leaves the window');
            self::assertStringContainsString('GET /v1/me/playlists is not sent', $used->getMessage());
        }
        foreach ([static fn () => $api->send('POST', 'playlists/p1/items', []), static fn () => $api->put('me/player/pause')] as $call) {
            try {
                $call();
                self::fail('Every single request of a read at the ceiling should wait.');
            } catch (ReadBudgetUsed) {
            }
        }

        self::assertSame(2, $sent);
        self::assertCount(2, $calls->calls);
    }

    #[Test]
    public function a_list_a_library_read_started_under_the_ceiling_finishes_past_it(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $calls->record($clock->now()->modify('-1 hour'), $clock->now()->modify('-1 day'));
        $pages = 0;
        $api = SpotifyTesting::api(static function () use (&$pages): MockResponse {
            ++$pages;

            return SpotifyTesting::json(['items' => [['n' => $pages]], 'next' => $pages < 3 ? SpotifyTesting::API.'me/tracks?offset='.(50 * $pages) : null]);
        }, clock: $clock, budget: SpotifyTesting::budget($calls, $clock, libraryRead: true, ceiling: 2));

        // Refused part-way, a list would start again from its first page on every try and use up the room it got.
        self::assertCount(3, iterator_to_array($api->entries('me/tracks'), false));

        self::assertCount(4, $calls->calls, 'its further pages count, past the ceiling');
        $this->expectException(ReadBudgetUsed::class);
        iterator_to_array($api->entries('me/tracks'));
    }

    #[Test]
    public function a_change_spotify_made_is_not_failed_by_a_count_that_failed(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $calls->broken = true;
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json(['snapshot_id' => 's2'])], clock: $clock, budget: SpotifyTesting::budget($calls, $clock, log: $log));

        self::assertSame(['snapshot_id' => 's2'], $api->send('POST', 'playlists/p1/items', ['uris' => ['spotify:track:t1'], 'position' => 0]));

        self::assertTrue($log->hasWarningThatContains('read_budget.count_failed'));
    }

    #[Test]
    public function a_library_read_at_the_ceiling_does_not_refresh_the_djs_expired_token(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $calls->record($clock->now(), $clock->now()->modify('-1 day'));
        $accounts = new InMemorySourceAccounts();
        $expired = SpotifyTesting::accessTokens('fake-refresh:dj', $accounts, '2026-12-15T09:00:00+00:00');

        try {
            SpotifyTesting::api([], clock: $clock, tokens: $expired, budget: SpotifyTesting::budget($calls, $clock, libraryRead: true, ceiling: 1))->get('me');
            self::fail('A read at the ceiling should wait.');
        } catch (ReadBudgetUsed) {
        }

        self::assertSame(0, $accounts->locks, 'no refresh at the accounts service');
    }

    #[Test]
    public function the_djs_own_calls_go_at_and_above_the_ceiling(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $calls = new InMemorySourceCalls();
        $api = SpotifyTesting::api(static fn (): MockResponse => SpotifyTesting::json(['snapshot_id' => 's2']), clock: $clock,
            budget: SpotifyTesting::budget($calls, $clock, ceiling: 1));

        $api->get('me');
        $api->send('POST', 'playlists/p1/items', []);
        $api->put('me/player/pause');

        self::assertCount(3, $calls->calls);
    }

    #[Test]
    public function calls_keep_the_pacer_s_interval_every_page_and_every_kind_of_call(): void
    {
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');
        $sent = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$sent, $clock): MockResponse {
            $sent[] = $clock->now()->format('H:i:s.u');

            return 1 === \count($sent) ? SpotifyTesting::json(['items' => [], 'next' => SpotifyTesting::API.'me/playlists?offset=50'])
                : SpotifyTesting::json(['items' => [], 'next' => null, 'snapshot_id' => 's2']);
        }, pacer: new CallPacer($clock, 1000));

        iterator_to_array($api->entries('me/playlists'));
        $api->send('POST', 'playlists/p1/items', []);
        $api->put('me/player/pause');

        self::assertSame(['10:00:00.000000', '10:00:01.000000', '10:00:02.000000', '10:00:03.000000'], $sent);
    }

    #[Test]
    public function a_block_another_process_records_while_a_call_waits_its_interval_holds_that_call_back(): void
    {
        $mock = new MockClock('2026-12-19T10:00:00+00:00');
        $blocks = new ArrayAdapter(clock: $mock);
        $until = new \DateTimeImmutable('2026-12-19T10:10:00+00:00');
        // The php container meets a 429 while the worker waits its interval: it stores the block in the shared pool.
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00', static fn () => $blocks->save($blocks->getItem(SpotifyBlock::KEY)->set($until)->expiresAt($until)));
        $sent = 0;
        $api = SpotifyTesting::api(static function () use (&$sent): MockResponse {
            ++$sent;

            return SpotifyTesting::json('me');
        }, clock: $mock, blocks: $blocks, pacer: new CallPacer($clock, 1000));
        $api->get('me');

        try {
            $api->get('me');
            self::fail('The call should be held back by the block recorded meanwhile.');
        } catch (SourceBusy $busy) {
            self::assertSame('2026-12-19T10:10:00+00:00', $busy->retryAt?->format(\DATE_ATOM));
        }

        self::assertSame(1, $sent);
        self::assertCount(1, $clock->slept);
    }

    #[Test]
    public function a_call_the_block_holds_back_waits_for_no_interval(): void
    {
        $mock = new MockClock('2026-12-19T10:00:00+00:00');
        $blocks = new ArrayAdapter(clock: $mock);
        try {
            SpotifyTesting::api([SpotifyTesting::json([], 429, ['retry-after' => '600'])], clock: $mock, blocks: $blocks)->get('me');
        } catch (SourceBusy) {
        }
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');
        $api = SpotifyTesting::api([], clock: $mock, blocks: $blocks, pacer: new CallPacer($clock, 1000));

        foreach ([1, 2] as $attempt) {
            try {
                $api->get('me');
                self::fail(\sprintf('Call %d should be held back.', $attempt));
            } catch (SourceBusy) {
            }
        }

        self::assertSame([], $clock->slept);
    }

    #[Test]
    public function the_moment_a_busy_answer_names_is_rounded_up_to_a_whole_second(): void
    {
        $clock = new MockClock('2026-12-19T13:29:59.250000+00:00');

        try {
            SpotifyTesting::api([SpotifyTesting::json([], 503, ['retry-after' => '1'])], clock: $clock)->get('me');
            self::fail('A busy Spotify should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertEquals(new \DateTimeImmutable('2026-12-19T13:30:01+00:00'), $busy->retryAt);
        }
    }

    #[Test]
    public function a_block_holds_back_the_refresh_of_an_expired_token_too(): void
    {
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $blocks = new ArrayAdapter(clock: $clock);
        try {
            SpotifyTesting::api([SpotifyTesting::json([], 429, ['retry-after' => '600'])], clock: $clock, blocks: $blocks)->get('me');
        } catch (SourceBusy) {
        }
        $accounts = new InMemorySourceAccounts();
        $expired = SpotifyTesting::accessTokens('fake-refresh:dj', $accounts, '2026-12-15T09:00:00+00:00');

        try {
            SpotifyTesting::api([], clock: $clock, tokens: $expired, blocks: $blocks)->get('me');
            self::fail('A call during the block should be SourceBusy.');
        } catch (SourceBusy) {
        }

        self::assertSame(0, $accounts->locks, 'no refresh at the accounts service');
    }

    #[Test]
    public function a_call_refused_by_the_block_names_the_call_in_its_log_line(): void
    {
        $clock = new MockClock('2026-12-19T12:14:56+00:00');
        $blocks = new ArrayAdapter(clock: $clock);
        try {
            SpotifyTesting::api([SpotifyTesting::json([], 429, ['retry-after' => '60'])], clock: $clock, blocks: $blocks)->get('me');
        } catch (SourceBusy) {
        }
        $log = new TestHandler();

        try {
            SpotifyTesting::api([], $log, $clock, blocks: $blocks)->get('https://api.spotify.com/v1/playlists/p1/items?offset=100&limit=100');
        } catch (SourceBusy $busy) {
            self::assertSame('Spotify blocks Flowkey until 2026-12-19T12:15:56+00:00: GET /v1/playlists/p1/items?offset=100&limit=100 is not sent.', $busy->getMessage());
        }
        try {
            SpotifyTesting::api([], $log, $clock, blocks: $blocks)->send('DELETE', 'playlists/p1/items', []);
        } catch (SourceBusy) {
        }
        self::assertSame([
            ['call' => 'GET /v1/playlists/p1/items?offset=100&limit=100', 'blocked_until' => '2026-12-19T12:15:56+00:00'],
            ['call' => 'DELETE /v1/playlists/p1/items', 'blocked_until' => '2026-12-19T12:15:56+00:00'],
        ], array_map(static fn ($record): array => $record->context, $log->getRecords()));
    }

    /** @return iterable<string, array{int}> */
    public static function refused(): iterable
    {
        yield 'forbidden' => [403];
        yield 'not found' => [404];
        yield 'bad request' => [400];
        yield 'a redirect it should not send' => [302];
        yield 'the first status that is no success' => [300];
    }

    /** @return iterable<string, array{\Closure(SpotifyApi): mixed, string}> */
    public static function calls(): iterable
    {
        yield 'a read' => [static fn (SpotifyApi $api): mixed => $api->get('me/playlists'), 'GET /v1/me/playlists'];
        yield 'a change' => [static fn (SpotifyApi $api): mixed => $api->send('POST', 'playlists/7dLMMa2dQ3tMcEq8cXEDvh/items', []), 'POST /v1/playlists/7dLMMa2dQ3tMcEq8cXEDvh/items'];
        yield 'a player command' => [static function (SpotifyApi $api): mixed {
            $api->put('me/player/pause');

            return null;
        }, 'PUT /v1/me/player/pause'];
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function a_token_spotify_rejects_early_is_refreshed_once_and_the_call_sent_again(\Closure $call, string $request): void
    {
        $sent = [];
        $answers = [SpotifyTesting::json(['error' => ['status' => 401, 'message' => 'Invalid access token']], 401), SpotifyTesting::json(['snapshot_id' => 'snap-2'])];
        $accounts = new InMemorySourceAccounts();
        $api = SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$sent, &$answers): MockResponse {
            $sent[] = [$method.' '.$url, SpotifyTesting::authorization($options), $options['body'] ?? null];

            return array_shift($answers) ?? throw new \LogicException('A third request.');
        }, tokens: SpotifyTesting::accessTokens('fake-refresh:dj', $accounts));

        $call($api);

        [$method, $path] = explode(' ', $request);
        self::assertSame([$method.' https://api.spotify.com'.$path, $method.' https://api.spotify.com'.$path], array_column($sent, 0));
        self::assertSame(['Authorization: Bearer '.SpotifyTesting::DJ_TOKEN, 'Authorization: Bearer fake-access:dj'], array_column($sent, 1));
        self::assertSame($sent[0][2], $sent[1][2], 'the same body');
        self::assertSame(1, $accounts->locks, 'one refresh');
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function a_401_whose_refresh_is_refused_means_spotify_no_longer_accepts_the_djs_login(\Closure $call, string $request): void
    {
        $sent = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$sent): MockResponse {
            $sent[] = $method.' '.$url;

            return SpotifyTesting::json(['error' => ['status' => 401, 'message' => 'Invalid access token']], 401);
        });

        try {
            $call($api);
            self::fail('A refused refresh should end their login.');
        } catch (LoginNoLongerAccepted $refused) {
            self::assertInstanceOf(LoginRefused::class, $refused->getPrevious());
        }
        self::assertSame([str_replace(' /v1/', ' https://api.spotify.com/v1/', $request)], $sent, 'not sent again');
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function a_second_401_after_the_refresh_means_spotify_no_longer_accepts_the_djs_login(\Closure $call, string $request): void
    {
        $refusal = static fn (): MockResponse => SpotifyTesting::json(['error' => ['status' => 401, 'message' => 'Invalid access token']], 401);
        $api = SpotifyTesting::api([$refusal(), $refusal()], tokens: SpotifyTesting::accessTokens('fake-refresh:dj'));

        try {
            $call($api);
            self::fail('A second 401 should end their login.');
        } catch (LoginNoLongerAccepted $notLoggedIn) {
            self::assertSame('Spotify refused their access token again after its refresh: the DJ has to log in again.', $notLoggedIn->getMessage());
            $refused = $notLoggedIn->getPrevious();
            self::assertInstanceOf(SpotifyRefused::class, $refused);
            self::assertSame(\sprintf('Spotify refused %s with 401.', $request), $refused->getMessage());
        }
    }

    #[Test]
    #[DataProvider('refused')]
    public function another_refusal_is_refused_with_its_status(int $status): void
    {
        $api = SpotifyTesting::api([SpotifyTesting::json(['error' => ['status' => $status, 'message' => 'Forbidden']], $status)]);

        try {
            $api->get('playlists/7dLMMa2dQ3tMcEq8cXEDvh/items');
            self::fail('A refusal should be SpotifyRefused.');
        } catch (SpotifyRefused $refused) {
            self::assertSame($status, $refused->status);
            self::assertNull($refused->reason);
            self::assertSame(\sprintf('Spotify refused GET /v1/playlists/7dLMMa2dQ3tMcEq8cXEDvh/items with %d.', $status), $refused->getMessage());
        }
    }

    #[Test]
    public function a_refusal_carries_spotifys_reason_and_its_log_line_too(): void
    {
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json(['error' => ['status' => 404, 'message' => 'Player command failed: No active device found', 'reason' => 'NO_ACTIVE_DEVICE']], 404)], $log);

        try {
            $api->put('me/player/pause');
            self::fail('A refusal should be SpotifyRefused.');
        } catch (SpotifyRefused $refused) {
            self::assertSame('NO_ACTIVE_DEVICE', $refused->reason);
            self::assertSame('Spotify refused PUT /v1/me/player/pause with 404 (NO_ACTIVE_DEVICE).', $refused->getMessage());
        }
        self::assertSame(['method' => 'PUT', 'path' => '/v1/me/player/pause', 'status' => 404, 'duration_ms' => 0, 'reason' => 'NO_ACTIVE_DEVICE'], $log->getRecords()[0]->context);
    }

    #[Test]
    public function the_first_refusal_status_logs_its_reason_too(): void
    {
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json(['error' => ['status' => 400, 'message' => 'Invalid track uri', 'reason' => 'UNKNOWN']], 400)], $log);

        try {
            $api->put('me/player/play', [], ['uris' => ['spotify:track:x']]);
            self::fail('A refusal should be SpotifyRefused.');
        } catch (SpotifyRefused) {
        }
        self::assertSame('UNKNOWN', $log->getRecords()[0]->context['reason'] ?? null);
    }

    /** @return iterable<string, array{\Closure(SpotifyApi): mixed}> */
    public static function putsThatCouldReplaceAPlaylist(): iterable
    {
        $move = ['range_start' => 0, 'insert_before' => 2, 'range_length' => 1];
        yield 'uris' => [static fn (SpotifyApi $api): mixed => $api->send('PUT', 'playlists/p1/items', ['uris' => ['spotify:track:t1']])];
        yield 'no uris at all' => [static fn (SpotifyApi $api): mixed => $api->send('PUT', 'playlists/p1/items', [])];
        yield 'a move with uris' => [static fn (SpotifyApi $api): mixed => $api->send('PUT', 'playlists/p1/items', $move + ['uris' => []])];
        yield 'over the whole url' => [static fn (SpotifyApi $api): mixed => $api->send('PUT', SpotifyApi::BASE.'playlists/p1/items', ['uris' => []])];
        yield 'with the path of the player in it' => [static fn (SpotifyApi $api): mixed => $api->send('PUT', 'playlists/me/player/items', ['uris' => []])];
        yield 'as a player command' => [static function (SpotifyApi $api): void { $api->put('playlists/p1/items', [], ['uris' => []]); }];
        yield 'uris in the query' => [static function (SpotifyApi $api) use ($move): void { $api->put('playlists/p1/items', ['uris' => 'spotify:track:t1'], $move); }];
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('putsThatCouldReplaceAPlaylist')]
    public function never_sends_a_put_that_could_replace_a_whole_playlist(\Closure $call): void
    {
        $calls = 0;
        $api = SpotifyTesting::api(static function () use (&$calls): MockResponse {
            ++$calls;

            return SpotifyTesting::json(['snapshot_id' => 's2']);
        });

        try {
            $call($api);
            self::fail('sent');
        } catch (\LogicException $bug) {
            self::assertSame('A PUT to a playlist only moves one entry: anything else could replace every track in it.', $bug->getMessage());
        }
        self::assertSame(0, $calls);
    }

    #[Test]
    public function a_success_just_below_the_refusals_is_read(): void
    {
        self::assertSame([], SpotifyTesting::api([SpotifyTesting::json(['items' => []], 299)])->get('me/playlists')['items']);
    }

    #[Test]
    public function an_answer_that_is_no_json_object_is_unexpected(): void
    {
        $this->expectException(UnexpectedSpotifyAnswer::class);

        SpotifyTesting::api([new MockResponse('<html>')])->get('me');
    }

    #[Test]
    public function a_put_sends_its_query_and_json_and_reads_no_answer(): void
    {
        $requests = [];
        $api = SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? null, SpotifyTesting::authorization($options)];

            return new MockResponse('', ['http_code' => 204]);
        });

        $api->put('me/player/play', ['device_id' => 'd1'], ['uris' => ['spotify:track:t1']]);

        self::assertSame([['PUT', 'https://api.spotify.com/v1/me/player/play?device_id=d1', '{"uris":["spotify:track:t1"]}',
            'Authorization: Bearer '.SpotifyTesting::DJ_TOKEN]], $requests);
    }

    #[Test]
    public function a_put_without_json_sends_an_empty_body_with_its_length(): void
    {
        $sent = [];
        $api = SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $headers = $options['normalized_headers'] ?? [];
            $sent = [$url, $options['body'] ?? null, \is_array($headers) ? $headers['content-length'] ?? null : null];

            return new MockResponse('', ['http_code' => 204]);
        });

        $api->put('me/player/seek', ['position_ms' => 90000]);

        self::assertSame(['https://api.spotify.com/v1/me/player/seek?position_ms=90000', '', ['Content-Length: 0']], $sent);
    }

    #[Test]
    public function a_busy_put_is_source_busy(): void
    {
        $this->expectException(SourceBusy::class);

        SpotifyTesting::api([SpotifyTesting::json([], 503)])->put('me/player/pause');
    }
}
