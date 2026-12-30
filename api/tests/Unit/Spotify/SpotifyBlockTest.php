<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Shared\Application\ActingUser;
use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\CallBudget;
use App\Spotify\SpotifyBlock;
use App\Tests\Support\InMemorySourceCalls;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class SpotifyBlockTest extends TestCase
{
    private ArrayAdapter $cache;
    private MockClock $clock;
    private TestHandler $log;
    private InMemorySourceCalls $calls;

    protected function setUp(): void
    {
        $this->calls = new InMemorySourceCalls();
        $this->clock = new MockClock('2026-12-19T12:14:56.500000+00:00');
        $this->cache = new ArrayAdapter(clock: $this->clock);
        $this->log = new TestHandler();
    }

    #[Test]
    public function without_a_block_a_call_may_go(): void
    {
        $this->block()->check('GET /v1/me');

        self::assertSame([], $this->log->getRecords());
    }

    #[Test]
    public function a_429_with_a_retry_after_blocks_every_call_until_that_moment_rounded_up_to_a_whole_second(): void
    {
        $this->block()->answered($this->response(429, '3600'));
        $this->clock->sleep(600);

        try {
            $this->block()->check('GET /v1/me/playlists');
            self::fail('A call during the block should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(3001, $busy->retryAfterSeconds);
            self::assertEquals(new \DateTimeImmutable('2026-12-19T13:14:57+00:00'), $busy->retryAt);
            self::assertSame('Spotify blocks Flowkey until 2026-12-19T13:14:57+00:00: GET /v1/me/playlists is not sent.', $busy->getMessage());
        }
        self::assertSame(['spotify.blocked', 'spotify.call_skipped'], array_map(static fn ($record): string => $record->message, $this->log->getRecords()));
        self::assertSame(['until' => '2026-12-19T13:14:57+00:00', 'seconds' => 3600, 'default' => false, 'calls_in_window' => 0], $this->log->getRecords()[0]->context);
        self::assertSame(['call' => 'GET /v1/me/playlists', 'blocked_until' => '2026-12-19T13:14:57+00:00'], $this->log->getRecords()[1]->context);
    }

    #[Test]
    public function a_block_logs_how_many_calls_flowkey_sent_in_the_last_24_hours_spotify_s_real_quota(): void
    {
        $this->calls->record(new \DateTimeImmutable('2026-12-18T12:00:00+00:00'), new \DateTimeImmutable('2026-12-18T00:00:00+00:00'));
        $this->calls->record(new \DateTimeImmutable('2026-12-19T12:07:48+00:00'), new \DateTimeImmutable('2026-12-18T00:00:00+00:00'), 851);

        $this->block()->answered($this->response(429, '73503'));

        self::assertSame(851, $this->log->getRecords()[0]->context['calls_in_window']);
    }

    #[Test]
    public function the_remaining_wait_rounds_up_to_a_whole_second(): void
    {
        $this->block()->answered($this->response(429, '10'));
        $this->clock->sleep(9.75);

        try {
            $this->block()->check('GET /v1/me');
            self::fail('A call during the block should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(1, $busy->retryAfterSeconds);
        }
    }

    #[Test]
    public function at_the_moment_spotify_named_calls_go_again(): void
    {
        $this->block()->answered($this->response(429, '10'));
        $this->clock->sleep(10.5);

        $this->block()->check('GET /v1/me');

        self::assertCount(1, $this->log->getRecords());
    }

    #[Test]
    public function the_block_is_shared_by_every_instance_on_the_same_pool(): void
    {
        $this->block()->answered($this->response(429, '60'));

        $this->expectException(SourceBusy::class);
        $this->block()->check('PUT /v1/me/player/play');
    }

    #[Test]
    public function a_shorter_block_does_not_end_a_longer_one(): void
    {
        $this->block()->answered($this->response(429, '3600'));
        $this->block()->answered($this->response(429, '5'));
        $this->clock->sleep(60);

        try {
            $this->block()->check('GET /v1/me');
            self::fail('The longer block should still hold.');
        } catch (SourceBusy $busy) {
            self::assertSame(3541, $busy->retryAfterSeconds);
        }
    }

    #[Test]
    public function a_longer_block_replaces_a_shorter_one(): void
    {
        $this->block()->answered($this->response(429, '5'));
        $this->block()->answered($this->response(429, '3600'));
        $this->clock->sleep(60);

        $this->expectException(SourceBusy::class);
        $this->expectExceptionMessage('Spotify blocks Flowkey until 2026-12-19T13:14:57+00:00');
        $this->block()->check('GET /v1/me');
    }

    #[Test]
    public function a_block_until_the_same_moment_is_no_news(): void
    {
        $this->block()->answered($this->response(429, '60'));
        $this->block()->answered($this->response(429, '60'));

        self::assertCount(1, $this->log->getRecords());
    }

    #[Test]
    public function a_block_the_pool_still_holds_after_its_end_holds_no_call_back(): void
    {
        $this->cache = new ArrayAdapter(clock: new MockClock('2026-12-19T12:14:56+00:00')); // its clock stands still
        $this->block()->answered($this->response(429, '60'));

        $this->clock->modify('2026-12-19T12:15:57+00:00');
        $this->block()->check('GET /v1/me');
        $this->clock->sleep(1);
        $this->block()->check('GET /v1/me');

        self::assertTrue($this->cache->hasItem(SpotifyBlock::KEY));
        self::assertCount(1, $this->log->getRecords());
    }

    #[Test]
    public function the_stored_block_leaves_the_pool_when_it_ends(): void
    {
        $this->block()->answered($this->response(429, '60'));

        $this->clock->sleep(60.4);
        self::assertTrue($this->cache->hasItem(SpotifyBlock::KEY));
        $this->clock->sleep(0.1);
        self::assertFalse($this->cache->hasItem(SpotifyBlock::KEY));
    }

    /** @return iterable<string, array{string|null}> */
    public static function noWaitNamed(): iterable
    {
        yield 'without a retry-after' => [null];
        yield 'with a wait of 0' => ['0'];
        yield 'with a date instead of seconds' => ['Wed, 21 Oct 2026 07:28:00 GMT'];
    }

    #[Test]
    #[DataProvider('noWaitNamed')]
    public function a_429_that_names_no_wait_blocks_for_spotifys_30_second_window(?string $retryAfter): void
    {
        $this->block()->answered($this->response(429, $retryAfter));
        $this->clock->sleep(30);

        try {
            $this->block()->check('GET /v1/me');
            self::fail('A call during the default block should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(1, $busy->retryAfterSeconds);
            self::assertEquals(new \DateTimeImmutable('2026-12-19T12:15:27+00:00'), $busy->retryAt);
        }
        self::assertSame(['until' => '2026-12-19T12:15:27+00:00', 'seconds' => 30, 'default' => true, 'calls_in_window' => 0], $this->log->getRecords()[0]->context);
        $this->clock->sleep(0.5);
        $this->block()->check('GET /v1/me');
    }

    #[Test]
    public function a_block_that_starts_on_a_whole_second_ends_on_it(): void
    {
        $this->clock->modify('2026-12-19T12:14:56+00:00');
        $this->block()->answered($this->response(429, '60'));

        $this->clock->sleep(59.999);
        $this->expectException(SourceBusy::class);
        $this->block()->check('GET /v1/me');
    }

    #[Test]
    public function a_block_that_starts_on_a_whole_second_has_passed_on_the_second_it_names(): void
    {
        $this->clock->modify('2026-12-19T12:14:56+00:00');
        $this->block()->answered($this->response(429, '60'));

        $this->clock->sleep(60);
        $this->block()->check('GET /v1/me');
        self::assertSame(['until' => '2026-12-19T12:15:56+00:00', 'seconds' => 60, 'default' => false, 'calls_in_window' => 0], $this->log->getRecords()[0]->context);
    }

    /** @return iterable<string, array{int, string|null}> */
    public static function noBlock(): iterable
    {
        yield 'a server error with a retry-after' => [503, '30'];
        yield 'a server error without one' => [500, null];
        yield 'a success' => [200, '30'];
    }

    #[Test]
    #[DataProvider('noBlock')]
    public function another_answer_blocks_nothing(int $status, ?string $retryAfter): void
    {
        $this->block()->answered($this->response($status, $retryAfter));

        $this->block()->check('GET /v1/me');

        self::assertFalse($this->cache->hasItem(SpotifyBlock::KEY));
        self::assertSame([], $this->log->getRecords());
    }

    private function block(): SpotifyBlock
    {
        $logger = new Logger('test', [$this->log]);

        return new SpotifyBlock($this->cache, $this->clock, $logger, new CallBudget($this->calls, new ActingUser(), $this->clock, $logger, 600, 50));
    }

    private function response(int $status, ?string $retryAfter): ResponseInterface
    {
        $headers = null === $retryAfter ? [] : ['retry-after' => $retryAfter];

        return new MockHttpClient(new MockResponse('{}', ['http_code' => $status, 'response_headers' => $headers]))->request('GET', 'https://api.spotify.com/v1/me');
    }
}
