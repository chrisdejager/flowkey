<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Account\Application\AccessTokens;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\Tokens;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Shared\Application\ActingUser;
use App\Shared\Infrastructure\CallBudget;
use App\Shared\Infrastructure\CallPacer;
use App\Spotify\SpotifyApi;
use App\Spotify\SpotifyBlock;
use App\Spotify\SpotifyCallLog;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Spotify in tests is MockHttpClient answering with JSON shaped like the spike's answers (tests/Fixtures/spotify,
 * invented titles): no test calls Spotify. The acting user holds a valid access token, DJ_TOKEN.
 */
final class SpotifyTesting
{
    public const string DJ_TOKEN = 'BQD-dj-access-token';
    public const string API = 'https://api.spotify.com/v1/';

    /**
     * @param array<string, mixed>|string  $body    a fixture's name, or the JSON itself
     * @param array<string, string>        $headers
     */
    public static function json(array|string $body, int $status = 200, array $headers = []): MockResponse
    {
        $json = \is_string($body)
            ? (string) file_get_contents(__DIR__.'/../Fixtures/spotify/'.$body.'.json')
            : json_encode($body, \JSON_THROW_ON_ERROR);

        return new MockResponse($json, ['http_code' => $status, 'response_headers' => $headers]);
    }

    /**
     * @param list<MockResponse>|\Closure $responses
     * @param CacheItemPoolInterface|null $blocks where SpotifyBlock keeps "blocked until": a fresh pool on $clock unless given
     * @param CallPacer|null              $pacer  no interval between calls unless given
     * @param CallBudget|null             $budget no library read, a window of its own, unless given (self::budget)
     */
    public static function api(array|\Closure $responses, TestHandler $log = new TestHandler(), MockClock $clock = new MockClock('2026-12-15T10:00:00+00:00'),
        ?AccessTokens $tokens = null, ?CacheItemPoolInterface $blocks = null, ?CallPacer $pacer = null, ?CallBudget $budget = null): SpotifyApi
    {
        $logger = new Logger('test', [$log]);
        $budget ??= self::budget(new InMemorySourceCalls(), $clock);

        return new SpotifyApi(new MockHttpClient($responses, self::API), $tokens ?? self::accessTokens(), new SpotifyCallLog($logger, $clock),
            new SpotifyBlock($blocks ?? new ArrayAdapter(clock: $clock), $clock, $logger, $budget), $pacer ?? new CallPacer($clock, 0), $budget, $clock);
    }

    /**
     * The calls' window on $calls; the calls are a library read's when $libraryRead, with $ceiling as the reads' ceiling
     * and room again once one call has left (a margin of one).
     */
    public static function budget(InMemorySourceCalls $calls, MockClock $clock, bool $libraryRead = false, int $ceiling = 600, TestHandler $log = new TestHandler()): CallBudget
    {
        $acting = new ActingUser();
        if ($libraryRead) {
            $acting->actAsLibraryRead(TestUser::id());
        }

        return new CallBudget($calls, $acting, $clock, new Logger('test', [$log]), $ceiling, 1);
    }

    /** @param array<array-key, mixed> $options a request's options as MockHttpClient hands them to a callback */
    public static function authorization(array $options): ?string
    {
        $headers = $options['normalized_headers'] ?? null;
        $authorization = \is_array($headers) && \is_array($headers['authorization'] ?? null) ? $headers['authorization'][0] ?? null : null;

        return \is_string($authorization) ? $authorization : null;
    }

    /**
     * @param array<array-key, mixed> $options
     *
     * @return array<array-key, mixed> the form a request sent
     */
    public static function form(array $options): array
    {
        $body = $options['body'] ?? null;
        parse_str(\is_string($body) ? $body : '', $form);

        return $form;
    }

    /**
     * The DJ's DJ_TOKEN, valid until $expiresAt (the clock of AccessTokens says 10:00); the fake identity provider refuses to
     * refresh it unless $refresh is one of its own (fake-refresh:…). $accountId is the DJ's id at the source.
     */
    public static function accessTokens(string $refresh = 'dj-refresh', InMemorySourceAccounts $accounts = new InMemorySourceAccounts(),
        string $expiresAt = '2026-12-15T11:00:00+00:00', string $accountId = 'dj'): AccessTokens
    {
        $accounts->save(SourceAccount::opened(TestUser::id(), FakeIdentityProvider::SOURCE, $accountId, 'DJ',
            new Tokens(new AccessToken(self::DJ_TOKEN), new RefreshToken($refresh), new \DateTimeImmutable($expiresAt))));
        $acting = new ActingUser();
        $acting->actAs(TestUser::id());

        return new AccessTokens($acting, $accounts, new FakeIdentityProvider(), new InlineTransaction(), new MockClock('2026-12-15T10:00:00+00:00'));
    }
}
