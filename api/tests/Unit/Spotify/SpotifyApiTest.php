<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Account\Application\Port\LoginRefused;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\SourceBusy;
use App\Spotify\SpotifyApi;
use App\Spotify\SpotifyRefused;
use App\Spotify\UnexpectedSpotifyAnswer;
use App\Tests\Support\InMemorySourceAccounts;
use App\Tests\Support\SpotifyTesting;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpotifyApiTest extends TestCase
{
    #[Test]
    public function a_call_carries_her_access_token_and_the_query(): void
    {
        $requests = [];
        $api = SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, SpotifyTesting::authorization($options)];

            return SpotifyTesting::json('me');
        });

        $me = $api->get('me', ['market' => 'from_token']);

        self::assertSame('her-spotify-id', $me['id']);
        self::assertSame([['GET', 'https://api.spotify.com/v1/me?market=from_token', 'Authorization: Bearer '.SpotifyTesting::HER_TOKEN]], $requests);
    }

    #[Test]
    public function pages_follow_the_next_links_until_there_is_none(): void
    {
        $urls = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$urls): MockResponse {
            $urls[] = $url;

            return SpotifyTesting::json(1 === \count($urls) ? 'playlists-1' : 'playlists-2');
        });

        $names = array_map(static fn (array $playlist): mixed => $playlist['name'], iterator_to_array($api->pages('me/playlists', ['limit' => 50])));

        self::assertSame(['Friday Flow 2026-12', 'Warm-ups together', 'Deep Listening (by another DJ)'], $names);
        self::assertSame(['https://api.spotify.com/v1/me/playlists?limit=50', 'https://api.spotify.com/v1/me/playlists?offset=50&limit=50'], $urls);
    }

    #[Test]
    public function entries_follow_the_next_links_and_keep_an_empty_entry_where_pages_leave_it_out(): void
    {
        $api = static fn (): SpotifyApi => SpotifyTesting::api([
            SpotifyTesting::json(['items' => [['id' => 'a'], null], 'next' => 'https://api.spotify.com/v1/x?offset=2']),
            SpotifyTesting::json(['items' => [['id' => 'b']], 'next' => null]),
        ]);

        self::assertSame([['id' => 'a'], null, ['id' => 'b']], iterator_to_array($api()->entries('x'), false));
        self::assertSame([['id' => 'a'], ['id' => 'b']], iterator_to_array($api()->pages('x'), false));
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
    public function a_next_link_off_the_web_api_is_refused_before_her_token_goes_there(string $next): void
    {
        $urls = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$urls, $next): MockResponse {
            $urls[] = $url;

            return SpotifyTesting::json(['items' => [['id' => 'p1']], 'next' => $next]);
        });

        try {
            iterator_to_array($api->pages('me/playlists'));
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
        self::assertStringNotContainsString(SpotifyTesting::HER_TOKEN, json_encode($record->toArray(), \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('Her', json_encode($record->context, \JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{int, array<string, string>, int}> */
    public static function busy(): iterable
    {
        yield 'rate limited' => [429, ['retry-after' => '7'], 7];
        yield 'rate limited without a wait' => [429, [], 1];
        yield 'rate limited with no wait at all' => [429, ['retry-after' => '0'], 1];
        yield 'a server error' => [500, [], 1];
        yield 'unavailable' => [503, ['retry-after' => '30'], 30];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('busy')]
    public function a_rate_limit_or_a_server_error_is_source_busy_with_the_wait(int $status, array $headers, int $wait): void
    {
        $log = new TestHandler();
        $api = SpotifyTesting::api([SpotifyTesting::json(['error' => ['status' => $status]], $status, $headers)], $log);

        try {
            $api->get('me/playlists');
            self::fail('A busy Spotify should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame($wait, $busy->retryAfterSeconds);
            self::assertSame(\sprintf('Spotify answered GET /v1/me/playlists with %d.', $status), $busy->getMessage());
            self::assertSame($status, $log->getRecords()[0]->context['status']);
        }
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
        }, tokens: SpotifyTesting::accessTokens('fake-refresh:her', $accounts));

        $call($api);

        [$method, $path] = explode(' ', $request);
        self::assertSame([$method.' https://api.spotify.com'.$path, $method.' https://api.spotify.com'.$path], array_column($sent, 0));
        self::assertSame(['Authorization: Bearer '.SpotifyTesting::HER_TOKEN, 'Authorization: Bearer fake-access:her'], array_column($sent, 1));
        self::assertSame($sent[0][2], $sent[1][2], 'the same body');
        self::assertSame(1, $accounts->locks, 'one refresh');
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function a_401_whose_refresh_is_refused_means_spotify_no_longer_accepts_her_login(\Closure $call, string $request): void
    {
        $sent = [];
        $api = SpotifyTesting::api(static function (string $method, string $url) use (&$sent): MockResponse {
            $sent[] = $method.' '.$url;

            return SpotifyTesting::json(['error' => ['status' => 401, 'message' => 'Invalid access token']], 401);
        });

        try {
            $call($api);
            self::fail('A refused refresh should end her login.');
        } catch (LoginNoLongerAccepted $refused) {
            self::assertInstanceOf(LoginRefused::class, $refused->getPrevious());
        }
        self::assertSame([str_replace(' /v1/', ' https://api.spotify.com/v1/', $request)], $sent, 'not sent again');
    }

    /** @param \Closure(SpotifyApi): mixed $call */
    #[Test]
    #[DataProvider('calls')]
    public function a_second_401_after_the_refresh_means_spotify_no_longer_accepts_her_login(\Closure $call, string $request): void
    {
        $refusal = static fn (): MockResponse => SpotifyTesting::json(['error' => ['status' => 401, 'message' => 'Invalid access token']], 401);
        $api = SpotifyTesting::api([$refusal(), $refusal()], tokens: SpotifyTesting::accessTokens('fake-refresh:her'));

        try {
            $call($api);
            self::fail('A second 401 should end her login.');
        } catch (LoginNoLongerAccepted $notLoggedIn) {
            self::assertSame('Spotify refused her access token again after its refresh: she has to log in again.', $notLoggedIn->getMessage());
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
            'Authorization: Bearer '.SpotifyTesting::HER_TOKEN]], $requests);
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
