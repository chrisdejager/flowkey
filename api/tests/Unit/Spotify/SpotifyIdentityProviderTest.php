<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Shared\Application\SourceBusy;
use App\Spotify\SpotifyCallLog;
use App\Spotify\SpotifyIdentityProvider;
use App\Tests\Support\SpotifyTesting;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final class SpotifyIdentityProviderTest extends TestCase
{
    private const string REDIRECT = 'https://flowkey.example/api/auth/callback';
    private const array TOKENS = ['access_token' => 'BQD-new', 'token_type' => 'Bearer', 'scope' => 'user-library-read',
        'expires_in' => 3600, 'refresh_token' => 'AQD-new-refresh'];

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];
    private TestHandler $log;

    protected function setUp(): void
    {
        $this->log = new TestHandler();
    }

    #[Test]
    public function it_is_the_spotify_source(): void
    {
        self::assertSame('spotify', $this->provider([])->source());
    }

    #[Test]
    public function the_authorize_url_asks_for_a_code_with_a_pkce_challenge_and_the_scopes(): void
    {
        $url = $this->provider([])->authorizeUrl('state+1', 'challenge_-1');

        self::assertSame('https://accounts.spotify.com/authorize', strtok($url, '?'));
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::assertSame([
            'client_id' => 'the-client-id',
            'response_type' => 'code',
            'redirect_uri' => self::REDIRECT,
            'code_challenge_method' => 'S256',
            'code_challenge' => 'challenge_-1',
            'state' => 'state+1',
            'scope' => 'playlist-read-private playlist-read-collaborative playlist-modify-private playlist-modify-public user-library-read user-library-modify user-read-playback-state user-modify-playback-state',
        ], $query);
        self::assertStringContainsString('scope=playlist-read-private%20playlist-read-collaborative', $url);
    }

    #[Test]
    public function the_code_is_exchanged_with_the_verifier_and_no_secret(): void
    {
        $tokens = $this->provider([SpotifyTesting::json(self::TOKENS)])->exchange('the-code', 'the-verifier');

        self::assertSame('BQD-new', $tokens->access->value);
        self::assertSame('AQD-new-refresh', $tokens->refresh->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-15T11:00:00+00:00'), $tokens->expiresAt);
        [$method, $url, $options] = $this->requests[0];
        self::assertSame(['POST', 'https://accounts.spotify.com/api/token'], [$method, $url]);
        self::assertSame(['grant_type' => 'authorization_code', 'code' => 'the-code', 'redirect_uri' => self::REDIRECT,
            'client_id' => 'the-client-id', 'code_verifier' => 'the-verifier'], SpotifyTesting::form($options));
        self::assertNull(SpotifyTesting::authorization($options));
        self::assertSame('/api/token', $this->log->getRecords()[0]->context['path']);
    }

    /** @return iterable<string, array{MockResponse, string}> */
    public static function failedExchanges(): iterable
    {
        yield 'a used code' => [SpotifyTesting::json(['error' => 'invalid_grant', 'error_description' => 'Invalid authorization code'], 400), 'Spotify refused the authorization_code: invalid_grant.'];
        yield 'a refusal without a reason' => [SpotifyTesting::json(['error_description' => 'Unauthorized'], 401), 'Spotify refused the authorization_code: 401.'];
        yield 'a busy Spotify' => [SpotifyTesting::json([], 503), 'Spotify could not finish the login now.'];
        yield 'an answer without a token' => [SpotifyTesting::json(['expires_in' => 3600, 'refresh_token' => 'r']), 'Spotify could not finish the login now.'];
        yield 'a login without a refresh token' => [SpotifyTesting::json(['access_token' => 'a', 'expires_in' => 3600]), 'Spotify could not finish the login now.'];
        yield 'no connection' => [new MockResponse('', ['error' => 'Could not resolve host']), 'Spotify could not finish the login now.'];
    }

    #[Test]
    #[DataProvider('failedExchanges')]
    public function a_failed_exchange_is_a_refused_login(MockResponse $answer, string $message): void
    {
        $this->expectException(LoginRefused::class);
        $this->expectExceptionMessage($message);

        $this->provider([$answer])->exchange('the-code', 'the-verifier');
    }

    #[Test]
    public function a_refresh_keeps_the_refresh_token_when_spotify_sends_none(): void
    {
        $tokens = $this->provider([SpotifyTesting::json(['access_token' => 'BQD-refreshed', 'expires_in' => 1800])])->refresh(new RefreshToken('AQD-old'));

        self::assertSame('BQD-refreshed', $tokens->access->value);
        self::assertSame('AQD-old', $tokens->refresh->value);
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:30:00+00:00'), $tokens->expiresAt);
        self::assertSame(['grant_type' => 'refresh_token', 'refresh_token' => 'AQD-old', 'client_id' => 'the-client-id'], SpotifyTesting::form($this->requests[0][2]));
    }

    #[Test]
    public function a_refresh_takes_a_new_refresh_token_when_spotify_sends_one(): void
    {
        self::assertSame('AQD-new-refresh', $this->provider([SpotifyTesting::json(self::TOKENS)])->refresh(new RefreshToken('AQD-old'))->refresh->value);
    }

    #[Test]
    public function a_revoked_refresh_token_is_a_refused_login(): void
    {
        $this->expectException(LoginRefused::class);
        $this->expectExceptionMessage('Spotify refused the refresh_token: invalid_grant.');

        $this->provider([SpotifyTesting::json(['error' => 'invalid_grant', 'error_description' => 'Refresh token revoked'], 400)])->refresh(new RefreshToken('AQD-old'));
    }

    #[Test]
    public function a_busy_spotify_on_a_refresh_is_busy_not_a_logout(): void
    {
        try {
            $this->provider([SpotifyTesting::json([], 429, ['retry-after' => '3'])])->refresh(new RefreshToken('AQD-old'));
            self::fail('A rate-limited refresh should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(3, $busy->retryAfterSeconds);
            self::assertSame('Spotify answered the refresh_token with 429.', $busy->getMessage());
        }
    }

    #[Test]
    public function a_refresh_spotify_cannot_be_reached_for_is_busy_not_a_logout(): void
    {
        try {
            $this->provider([new MockResponse('', ['error' => 'Idle timeout reached'])])->refresh(new RefreshToken('AQD-old'));
            self::fail('An unreachable accounts service should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(1, $busy->retryAfterSeconds);
            self::assertSame('Spotify\'s accounts service could not be reached for the refresh.', $busy->getMessage());
            self::assertInstanceOf(TransportExceptionInterface::class, $busy->getPrevious());
        }
    }

    #[Test]
    public function a_refused_refresh_is_refused_whatever_its_body(): void
    {
        $this->expectException(LoginRefused::class);
        $this->expectExceptionMessage('Spotify refused the refresh_token: 400.');

        $this->provider([new MockResponse('<html>Bad Request</html>', ['http_code' => 400])])->refresh(new RefreshToken('AQD-old'));
    }

    #[Test]
    public function the_profile_is_the_djs_spotify_id_and_name(): void
    {
        $profile = $this->provider([SpotifyTesting::json('me')])->profile(new AccessToken('BQD-new'));

        self::assertSame('dj-spotify-id', $profile->externalId);
        self::assertSame('DJ', $profile->displayName);
        [$method, $url, $options] = $this->requests[0];
        self::assertSame(['GET', 'https://api.spotify.com/v1/me', 'Authorization: Bearer BQD-new'], [$method, $url, SpotifyTesting::authorization($options)]);
    }

    #[Test]
    public function a_profile_without_a_name_is_named_by_its_id(): void
    {
        self::assertSame('dj-spotify-id', $this->provider([SpotifyTesting::json(['id' => 'dj-spotify-id', 'display_name' => null])])->profile(new AccessToken('t'))->displayName);
    }

    #[Test]
    public function an_account_that_is_no_tester_gets_no_profile(): void
    {
        $this->expectException(NotAllowedTester::class);

        $this->provider([SpotifyTesting::json(['error' => ['status' => 403, 'message' => 'User not registered in the Developer Dashboard']], 403)])->profile(new AccessToken('t'));
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failedProfiles(): iterable
    {
        yield 'a refusal' => [SpotifyTesting::json([], 401)];
        yield 'another status than 200' => [SpotifyTesting::json(['id' => 'x'], 201)];
        yield 'a profile without an id' => [SpotifyTesting::json(['display_name' => 'DJ'])];
        yield 'no connection' => [new MockResponse('', ['error' => 'Could not resolve host'])];
    }

    #[Test]
    #[DataProvider('failedProfiles')]
    public function a_failed_profile_is_a_refused_login(MockResponse $answer): void
    {
        $this->expectException(LoginRefused::class);

        $this->provider([$answer])->profile(new AccessToken('t'));
    }

    /** @param list<MockResponse> $answers */
    private function provider(array $answers): SpotifyIdentityProvider
    {
        $requests = &$this->requests;
        $clock = new MockClock('2026-12-15T10:00:00+00:00');
        $record = static function (string $method, string $url, array $options) use (&$requests, &$answers): MockResponse {
            $requests[] = [$method, $url, $options];

            return array_shift($answers) ?? throw new \LogicException('No answer left for '.$url);
        };

        return new SpotifyIdentityProvider(new MockHttpClient($record, 'https://accounts.spotify.com/'), new MockHttpClient($record, SpotifyTesting::API),
            new SpotifyCallLog(new Logger('test', [$this->log]), $clock), $clock, 'the-client-id', self::REDIRECT);
    }
}
