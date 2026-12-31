<?php

declare(strict_types=1);

namespace App\Tests\Api\Playback;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Shared\Application\ActingUser;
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

    private const string NOTHING = '{"state":"nothing","positionMs":0,"track":null,"playlist":null,"device":null}';

    private const array LAPTOP = ['id' => 'fake-laptop', 'name' => 'Fake laptop', 'kind' => 'computer', 'takesVolume' => true, 'volumePercent' => 70];

    private const string OTHER_USER = '019ab0c0-0000-7000-8000-0000000000ff';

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
            [FakeSource::track('copper', bpm: 104.0, title: 'Copper Wire', artist: 'Nordvik Collective'), FakeSource::track('other'),
                new FakeTrack('not-the-djs', 'Sunday Bells', ['Ama Lindqvist'], 305000, null, null, null, null)],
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
    public function a_track_of_the_djs_library_plays_on_where_spotify_is_as_the_dj_sees_it_in_the_djs_lists_in_the_djs_playlist(): void
    {
        $this->play('copper', 30000, $this->playlistId('Flowing 2025'));
        $this->service(Connection::class)->insert('bpm_correction', ['user_id' => TestUser::ID, 'recording_id' => $this->recordingId('Copper Wire'), 'factor' => 0.5]);
        $this->clock->sleep(60);

        $this->player();

        self::assertSame([
            'state' => 'playing',
            'positionMs' => 90000,
            'track' => [
                'source' => 'fake', 'reference' => 'copper', 'title' => 'Copper Wire', 'artists' => ['Nordvik Collective'], 'durationMs' => 200000, 'inLibrary' => true,
                'recordingId' => $this->recordingId('Copper Wire'), 'key' => '8A', 'bpm' => 52, 'bpmFactor' => 0.5,
            ],
            'playlist' => ['id' => $this->playlistId('Flowing 2025'), 'name' => 'Flowing 2025'],
            'device' => self::LAPTOP,
        ], $this->json());
    }

    #[Test]
    public function played_on_its_own_it_plays_from_no_playlist(): void
    {
        $this->play('copper', 0);

        $this->player();

        self::assertSame('playing', $this->json()['state']);
        self::assertNull($this->json()['playlist']);
    }

    /** Only a playlist in the DJ's index is shown: not another Flowkey user's, not one Flowkey has not read. */
    #[Test]
    #[DataProvider('notOwnPlaylists')]
    public function in_a_playlist_that_is_not_one_of_the_djs_it_plays_from_no_playlist(string $externalId): void
    {
        $this->service(Connection::class)->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->service(Connection::class)->insert('playlist', ['id' => '019ab0c0-1111-7000-8000-0000000000aa', 'user_id' => self::OTHER_USER, 'source' => 'fake',
            'external_id' => 'theirs', 'name' => 'Their set', 'snapshot_id' => 's1', 'editable' => 'true', 'items_known' => 'true', 'track_count' => 0]);
        $this->service(ActingUser::class)->actAs(TestUser::id());
        $this->service(FakePlayer::class)->play(new TrackReference('fake', 'copper'), new PositionMs(0), new PlaylistContext('fake', $externalId));

        $this->player();

        self::assertSame('playing', $this->json()['state']);
        self::assertNull($this->json()['playlist']);
    }

    /** @return iterable<string, array{string}> */
    public static function notOwnPlaylists(): iterable
    {
        yield 'another Flowkey user\'s' => ['theirs'];
        yield 'one Flowkey does not know' => ['unknown'];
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

    /**
     * At or past the end of the track the fake has played it to its end: nothing plays (it knows no next track), on the
     * device it played on.
     */
    #[Test]
    #[DataProvider('atTheEnd')]
    public function nothing_plays_at_or_past_the_end_of_the_track(int $seconds): void
    {
        $this->play('copper', 190000);
        $this->clock->sleep($seconds);

        $this->player();

        self::assertSame(['state' => 'nothing', 'positionMs' => 0, 'track' => null, 'playlist' => null, 'device' => self::LAPTOP], $this->json());
    }

    #[Test]
    public function on_another_device_it_plays_there(): void
    {
        $this->play('copper', 30000);
        $this->client->request('POST', '/api/commands/play-on', server: ['CONTENT_TYPE' => 'application/json'], content: '{"deviceId":"fake-phone"}');

        $this->player();

        self::assertSame('playing', $this->json()['state']);
        self::assertSame(['id' => 'fake-phone', 'name' => 'Fake phone', 'kind' => 'phone', 'takesVolume' => false, 'volumePercent' => null], $this->json()['device']);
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

    /**
     * A reference the DJ does not have plays as the source names it (the fake source's catalog holds it), not in their
     * library, from the DJ's playlist when it plays in one.
     */
    #[Test]
    public function a_track_that_is_not_in_the_djs_library_plays_as_spotify_names_it(): void
    {
        $this->play('not-the-djs', 30000, $this->playlistId('Flowing 2025'));
        $this->clock->sleep(60);

        $this->player();

        self::assertSame([
            'state' => 'playing',
            'positionMs' => 90000,
            'track' => ['source' => 'fake', 'reference' => 'not-the-djs', 'title' => 'Sunday Bells', 'artists' => ['Ama Lindqvist'], 'durationMs' => 305000, 'inLibrary' => false],
            'playlist' => ['id' => $this->playlistId('Flowing 2025'), 'name' => 'Flowing 2025'],
            'device' => self::LAPTOP,
        ], $this->json());
    }

    #[Test]
    public function without_an_active_device_nothing_plays(): void
    {
        $this->play('copper', 0);
        $this->service(FakePlayer::class)->setActiveDevice(false);

        $this->player();

        self::assertSame(self::NOTHING, $this->client->getResponse()->getContent());
    }

    /** What Spotify played, as it reports it, also whether the track is in the DJ's library. */
    #[Test]
    public function each_question_logs_what_spotify_played(): void
    {
        $log = $this->log();
        $this->player('focus');
        $this->play('copper', 0, $this->playlistId('Flowing 2025'));
        $this->player('track_end');
        $this->play('not-the-djs', 0);
        $this->player('focus');

        self::assertSame([
            ['reason' => 'focus', 'state' => 'nothing', 'in_library' => null, 'context' => 'none', 'device_kind' => null],
            ['reason' => 'track_end', 'state' => 'playing', 'in_library' => true, 'context' => 'playlist', 'device_kind' => 'computer'],
            ['reason' => 'focus', 'state' => 'playing', 'in_library' => false, 'context' => 'none', 'device_kind' => 'computer'],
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
    public function the_dj_has_to_be_logged_in(): void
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
