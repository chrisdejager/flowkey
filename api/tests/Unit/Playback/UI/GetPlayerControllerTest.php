<?php

declare(strict_types=1);

namespace App\Tests\Unit\Playback\UI;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Query\LibraryTrack;
use App\Library\Application\Query\LibraryTrackQuery;
use App\Library\Application\Query\PlaylistPage;
use App\Library\Application\Query\PlaylistsQuery;
use App\Library\Application\Query\PlaylistSummary;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Playback\Application\Port\Player;
use App\Playback\Application\Query\GetPlayerHandler;
use App\Playback\Domain\Device;
use App\Playback\Domain\DeviceKind;
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlayingItem;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Domain\VolumePercent;
use App\Playback\UI\Http\GetPlayerController;
use App\Shared\Domain\UserId;
use App\Shared\UI\InvalidQuery;
use App\Tests\Support\TestUser;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `player.synced` line says what Spotify played, whatever the bar is answered; the playlist it plays from is one of
 * the DJ's or none, whatever the context (the API test covers the rest).
 */
final class GetPlayerControllerTest extends TestCase
{
    /** @param array<string, mixed> $logged */
    #[Test]
    #[DataProvider('played')]
    public function the_log_line_says_what_spotify_played_and_where_from(?NowPlaying $now, array $logged): void
    {
        $log = new TestHandler();
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test', [$log]));

        $controller(new Request(['reason' => 'focus']));

        self::assertSame([['reason' => 'focus'] + $logged + ['device_kind' => $now?->device?->kind->value]], array_map(static fn ($record): array => $record->context, $log->getRecords()));
    }

    /** @param array{id: string, name: string}|null $playlist */
    #[Test]
    #[DataProvider('contexts')]
    public function it_plays_from_the_djs_playlist_only(?PlaylistContext $in, bool $inAnotherContext, ?array $playlist): void
    {
        $now = new NowPlaying(new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), new PositionMs(1), true, $in, $inAnotherContext);
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame($playlist, $body['playlist']);
    }

    /**
     * What the bar is answered: the DJ's view of a track of theirs; Spotify's title, artists and duration for a track
     * not in the DJ's library, and for an episode or a local file (no reference); nothing at or past the end of the
     * duration it shows.
     *
     * @param array<string, mixed>|null $track
     */
    #[Test]
    #[DataProvider('answers')]
    public function the_bar_is_answered_what_plays(PlayingItem $item, int $at, string $state, ?array $track): void
    {
        $now = new NowPlaying($item, new PositionMs($at), true, null);
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['state' => $state, 'track' => $track], ['state' => $body['state'], 'track' => $body['track']]);
    }

    /** @return iterable<string, array{PlayingItem, int, string, array<string, mixed>|null}> */
    public static function answers(): iterable
    {
        $own = ['source' => 'fake', 'reference' => 'copper', 'title' => 'Copper Wire', 'artists' => ['Nordvik Collective'], 'durationMs' => 200000, 'inLibrary' => true,
            'recordingId' => 'rec-1', 'key' => '8A', 'bpm' => 104, 'bpmFactor' => 1];
        $notOwn = new PlayingItem(new TrackReference('fake', 'not-the-djs'), 'Sunday Bells', ['Ama Lindqvist', 'Oro'], 305000);
        $notOwnView = ['source' => 'fake', 'reference' => 'not-the-djs', 'title' => 'Sunday Bells', 'artists' => ['Ama Lindqvist', 'Oro'], 'durationMs' => 305000, 'inLibrary' => false];
        $episode = new PlayingItem(null, 'Morning talk', ['Dance Radio'], 1800000);
        yield 'theirs, as the DJ sees it (whatever Spotify calls it)' => [new PlayingItem(new TrackReference('fake', 'copper'), 'Copper (edit)', [], 1), 1, 'playing', $own];
        yield 'theirs, a moment before its end' => [new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), 199999, 'playing', $own];
        yield 'theirs, at its end' => [new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), 200000, 'nothing', null];
        yield 'not in their library, as Spotify gives it' => [$notOwn, 1, 'playing', $notOwnView];
        yield 'not in their library, a moment before its end' => [$notOwn, 304999, 'playing', $notOwnView];
        yield 'not in their library, at its end' => [$notOwn, 305000, 'nothing', null];
        yield 'an episode, without a reference' => [$episode, 1, 'playing',
            ['source' => null, 'reference' => null, 'title' => 'Morning talk', 'artists' => ['Dance Radio'], 'durationMs' => 1800000, 'inLibrary' => false]];
        yield 'no duration (Spotify always says one): at its end' => [new PlayingItem(new TrackReference('fake', 'not-the-djs'), '', [], 0), 0, 'nothing', null];
    }

    /** A track not in the DJ's library and a local file play from their playlist as one of theirs does. */
    #[Test]
    #[DataProvider('notOwn')]
    public function what_is_not_the_djs_plays_from_the_djs_playlist_too(PlayingItem $item): void
    {
        $now = new NowPlaying($item, new PositionMs(1), false, new PlaylistContext('fake', 'flowing'));
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['paused', ['id' => 'p-1', 'name' => 'Flowing 2025']], [$body['state'], $body['playlist']]);
    }

    /** @return iterable<string, array{PlayingItem}> */
    public static function notOwn(): iterable
    {
        yield 'a track not in their library' => [new PlayingItem(new TrackReference('fake', 'not-the-djs'), 'Sunday Bells', ['Ama Lindqvist'], 305000)];
        yield 'a local file' => [new PlayingItem(null, 'mix-intro.mp3', [], 60000)];
    }

    /** @param array<string, mixed> $view */
    #[Test]
    #[DataProvider('devices')]
    public function the_bar_is_told_whether_the_device_takes_a_volume(?VolumePercent $volume, array $view): void
    {
        $now = new NowPlaying(new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), new PositionMs(1), true, null,
            device: new Device('d-1', 'Their device', DeviceKind::Phone, true, true, $volume));
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test'));

        $body = json_decode((string) $controller(new Request(['reason' => 'focus']))->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertSame(['id' => 'd-1', 'name' => 'Their device', 'kind' => 'phone'] + $view, $body['device']);
    }

    /** @return iterable<string, array{VolumePercent|null, array<string, mixed>}> */
    public static function devices(): iterable
    {
        yield 'at a volume' => [new VolumePercent(40), ['takesVolume' => true, 'volumePercent' => 40]];
        yield 'that sets its own' => [null, ['takesVolume' => false, 'volumePercent' => null]];
    }

    #[Test]
    public function any_other_reason_is_refused(): void
    {
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing(null)), self::library(), self::playlists(asked: false), self::user(), new Logger('test'));

        $this->expectException(InvalidQuery::class);
        $this->expectExceptionMessage('reason is focus or track_end.');

        $controller(new Request(['reason' => 'timer']));
    }

    /** Nothing plays for the bar (the track is at its end), so it plays from no playlist: Library is not asked. */
    #[Test]
    public function it_asks_for_no_playlist_when_nothing_plays_for_the_bar(): void
    {
        $now = new NowPlaying(new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), new PositionMs(200000), true, new PlaylistContext('fake', 'flowing'));
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(asked: false), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        self::assertSame('{"state":"nothing","positionMs":0,"track":null,"playlist":null,"device":null}', $response->getContent());
    }

    /** @return iterable<string, array{PlaylistContext|null, bool, array{id: string, name: string}|null}> */
    public static function contexts(): iterable
    {
        yield 'their playlist' => [new PlaylistContext('fake', 'flowing'), false, ['id' => 'p-1', 'name' => 'Flowing 2025']];
        yield 'a playlist that is not theirs' => [new PlaylistContext('fake', 'theirs'), false, null];
        yield 'their playlist\'s id in another source' => [new PlaylistContext('radio', 'flowing'), false, null];
        yield 'an album, an artist or their Liked songs' => [null, true, null];
        yield 'on its own' => [null, false, null];
    }

    /** @return iterable<string, array{NowPlaying|null, array<string, mixed>}> */
    public static function played(): iterable
    {
        $own = new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0);
        $episode = new PlayingItem(null, 'Morning talk', ['Dance Radio'], 1800000);
        yield 'nothing' => [null, ['state' => 'nothing', 'in_library' => null, 'context' => 'none']];
        yield 'in a playlist' => [new NowPlaying($own, new PositionMs(1), true, new PlaylistContext('fake', 'flowing')),
            ['state' => 'playing', 'in_library' => true, 'context' => 'playlist']];
        yield 'paused in an album' => [new NowPlaying($own, new PositionMs(1), false, null, true), ['state' => 'paused', 'in_library' => true, 'context' => 'other']];
        yield 'on its own' => [new NowPlaying($own, new PositionMs(1), true, null), ['state' => 'playing', 'in_library' => true, 'context' => 'none']];
        yield 'past its end: the bar is answered nothing' => [new NowPlaying($own, new PositionMs(200000), true, null),
            ['state' => 'playing', 'in_library' => true, 'context' => 'none']];
        yield 'an episode' => [new NowPlaying($episode, new PositionMs(1), true, null, true), ['state' => 'playing', 'in_library' => false, 'context' => 'other']];
        yield 'on their phone' => [new NowPlaying($own, new PositionMs(1), true, null, device: new Device('phone-2', 'DJ phone', DeviceKind::Phone, true, true, null)),
            ['state' => 'playing', 'in_library' => true, 'context' => 'none']];
    }

    private static function playing(?NowPlaying $now): Player
    {
        return new class($now) implements Player {
            public function __construct(private readonly ?NowPlaying $now)
            {
            }

            public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void
            {
            }

            public function pause(): void
            {
            }

            public function seek(PositionMs $to): void
            {
            }

            public function resume(): void
            {
            }

            public function now(): ?NowPlaying
            {
                return $this->now;
            }

            public function devices(): array
            {
                return [];
            }

            public function playOn(string $deviceId): void
            {
            }

            public function setVolume(VolumePercent $to): void
            {
            }
        };
    }

    /** The DJ's library holds copper, 200 s long. */
    private static function library(): LibraryTrackQuery
    {
        return new class implements LibraryTrackQuery {
            public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack
            {
                return 'copper' === $externalId ? new LibraryTrack('rec-1', 'Copper Wire', ['Nordvik Collective'], '8A', 104.0, 1.0, 200000) : null;
            }
        };
    }

    /** The DJ's playlists: flowing, of the fake source. Not $asked: a question about one fails the test. */
    private static function playlists(bool $asked = true): PlaylistsQuery
    {
        return new class($asked) implements PlaylistsQuery {
            public function __construct(private readonly bool $asked)
            {
            }

            public function page(UserId $user, string $search, int $offset, int $limit): PlaylistPage
            {
                throw new \LogicException('not asked');
            }

            public function byIds(UserId $user, array $ids): array
            {
                throw new \LogicException('not asked');
            }

            public function reference(UserId $user, PlaylistId $id): PlaylistReference
            {
                throw new \LogicException('not asked');
            }

            public function byReference(UserId $user, string $source, string $externalId): ?PlaylistSummary
            {
                if (!$this->asked) {
                    throw new \LogicException('not asked');
                }
                $own = TestUser::ID === $user->toString() && 'fake' === $source && 'flowing' === $externalId;

                return $own ? new PlaylistSummary('p-1', 'Flowing 2025', 4, true) : null;
            }
        };
    }

    private static function user(): CurrentUser
    {
        return new class implements CurrentUser {
            public function id(): UserId
            {
                return TestUser::id();
            }
        };
    }
}
