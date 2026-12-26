<?php

declare(strict_types=1);

namespace App\Tests\Api\Playback;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/** GET /api/player on the fake player, which keeps what Flowkey played, with a clock the test moves. */
final class GetPlayerTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string NOTHING = '{"playlist":null,"device":null,"state":"nothing","positionMs":0,"track":null}';

    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $clock = self::mockTime('2026-12-26T10:00:00+00:00');
        self::assertInstanceOf(MockClock::class, $clock);
        $this->clock = $clock;
        $this->service(FakePlayer::class)->setActiveDevice(true);
        $items = FakeSource::items(['copper', 'other']);
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('flowing_2025', 'Flowing 2025', true, FakePlaylist::snapshotOf($items), $items)],
            [FakeSource::track('copper', bpm: 104.0, title: 'Copper Wire', artist: 'Nordvik Collective'), FakeSource::track('other'), FakeSource::track('not-hers')],
        ));
        $this->readLibrary();
    }

    #[Test]
    public function nothing_plays_before_anything_was_played(): void
    {
        $this->player();

        self::assertResponseIsSuccessful();
        self::assertSame(self::NOTHING, $this->client->getResponse()->getContent());
    }

    #[Test]
    public function a_track_of_her_library_plays_on_where_spotify_is_as_she_sees_it_in_her_lists(): void
    {
        $this->play('copper', 30000);
        $this->service(Connection::class)->insert('bpm_correction', ['user_id' => TestUser::ID, 'recording_id' => $this->recordingId('Copper Wire'), 'factor' => 0.5]);
        $this->clock->sleep(60);

        $this->player();

        self::assertSame([
            'playlist' => null,
            'device' => null,
            'state' => 'playing',
            'positionMs' => 90000,
            'track' => [
                'source' => 'fake', 'reference' => 'copper', 'title' => 'Copper Wire', 'artists' => ['Nordvik Collective'], 'durationMs' => 200000, 'inLibrary' => true,
                'recordingId' => $this->recordingId('Copper Wire'), 'key' => '8A', 'bpm' => 52, 'bpmFactor' => 0.5,
            ],
        ], $this->json());
    }

    #[Test]
    public function paused_it_is_paused_where_it_was(): void
    {
        $this->play('copper', 30000);
        $this->clock->sleep(10);
        $this->client->request('POST', '/api/commands/pause', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        $this->clock->sleep(60);

        $this->player();

        self::assertSame('paused', $this->json()['state']);
        self::assertSame(40000, $this->json()['positionMs']);
    }

    /** At or past the end of the track the fake has played it to its end: nothing plays (it knows no next track). */
    #[Test]
    #[DataProvider('atTheEnd')]
    public function nothing_plays_at_or_past_the_end_of_the_track(int $seconds): void
    {
        $this->play('copper', 190000);
        $this->clock->sleep($seconds);

        $this->player();

        self::assertSame(self::NOTHING, $this->client->getResponse()->getContent());
    }

    /** @return iterable<string, array{int}> */
    public static function atTheEnd(): iterable
    {
        yield 'at its end' => [10];
        yield 'past it' => [11];
    }

    #[Test]
    public function a_second_before_the_end_it_still_plays(): void
    {
        $this->play('copper', 190000);
        $this->clock->sleep(9.999);

        $this->player();

        self::assertSame(199999, $this->json()['positionMs']);
    }

    #[Test]
    public function a_track_that_is_not_in_her_library_is_nothing_for_now(): void
    {
        $this->play('not-hers', 0);

        $this->player();

        self::assertSame(self::NOTHING, $this->client->getResponse()->getContent());
    }

    #[Test]
    public function without_an_active_device_nothing_plays(): void
    {
        $this->play('copper', 0);
        $this->service(FakePlayer::class)->setActiveDevice(false);

        $this->player();

        self::assertSame(self::NOTHING, $this->client->getResponse()->getContent());
    }

    /** What Spotify played, as it reports it: the bar is answered nothing for a track not in her library. */
    #[Test]
    public function each_question_logs_what_spotify_played(): void
    {
        $log = $this->log();
        $this->player('focus');
        $this->play('copper', 0, $this->playlistId('Flowing 2025'));
        $this->player('track_end');
        $this->play('not-hers', 0);
        $this->player('focus');

        self::assertSame([
            ['reason' => 'focus', 'state' => 'nothing', 'in_library' => null, 'context' => 'none', 'device_kind' => null],
            ['reason' => 'track_end', 'state' => 'playing', 'in_library' => true, 'context' => 'playlist', 'device_kind' => null],
            ['reason' => 'focus', 'state' => 'playing', 'in_library' => false, 'context' => 'none', 'device_kind' => null],
        ], array_values(array_map(static fn ($record): array => $record->context, array_filter($log->getRecords(), static fn ($record): bool => 'player.synced' === $record->message))));
    }

    #[Test]
    #[DataProvider('badReasons')]
    public function a_reason_that_is_not_focus_or_track_end_answers_400(string $query): void
    {
        $this->client->request('GET', '/api/player'.$query);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_query', $this->json()['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function badReasons(): iterable
    {
        yield 'none' => [''];
        yield 'another' => ['?reason=timer'];
    }

    #[Test]
    public function she_has_to_be_logged_in(): void
    {
        $this->logOut();

        $this->player();

        self::assertResponseStatusCodeSame(401);
    }

    private function player(string $reason = 'focus'): void
    {
        $this->client->request('GET', '/api/player?reason='.$reason);
    }

    private function play(string $reference, int $positionMs, ?string $playlistId = null): void
    {
        $in = null === $playlistId ? [] : ['playlistId' => $playlistId];
        $this->client->request('POST', '/api/commands/play', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['source' => 'fake', 'reference' => $reference, 'positionMs' => $positionMs] + $in, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);
    }

    /** The app's log from here on (it logs at warning and up to a file in tests). */
    private function log(): TestHandler
    {
        $logger = self::getContainer()->get('logger');
        self::assertInstanceOf(Logger::class, $logger);
        $log = new TestHandler();
        $logger->pushHandler($log);

        return $log;
    }
}
