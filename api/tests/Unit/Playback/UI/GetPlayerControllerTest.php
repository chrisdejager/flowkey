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
use App\Playback\Domain\NowPlaying;
use App\Playback\Domain\PlayingItem;
use App\Playback\Domain\PlaylistContext;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\UI\Http\GetPlayerController;
use App\Shared\Domain\UserId;
use App\Tests\Support\TestUser;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The `player.synced` line says what Spotify played, whatever the bar is answered; the playlist it plays from is one of
 * hers or none, whatever the context (the API test covers the rest).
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

        self::assertSame([['reason' => 'focus'] + $logged + ['device_kind' => null]], array_map(static fn ($record): array => $record->context, $log->getRecords()));
    }

    /** @param array{id: string, name: string}|null $playlist */
    #[Test]
    #[DataProvider('contexts')]
    public function it_plays_from_her_playlist_only(?PlaylistContext $in, bool $inAnotherContext, ?array $playlist): void
    {
        $now = new NowPlaying(new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0), new PositionMs(1), true, $in, $inAnotherContext);
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        $body = json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame($playlist, $body['playlist']);
    }

    /** Nothing plays for the bar (an item not in her library), so it plays from no playlist: Library is not asked. */
    #[Test]
    public function it_asks_for_no_playlist_when_the_track_is_not_hers(): void
    {
        $now = new NowPlaying(new PlayingItem(new TrackReference('fake', 'not-hers'), '', [], 0), new PositionMs(1), true, new PlaylistContext('fake', 'flowing'));
        $controller = new GetPlayerController(new GetPlayerHandler(self::playing($now)), self::library(), self::playlists(asked: false), self::user(), new Logger('test'));

        $response = $controller(new Request(['reason' => 'focus']));

        self::assertSame('{"state":"nothing","positionMs":0,"track":null,"playlist":null,"device":null}', $response->getContent());
    }

    /** @return iterable<string, array{PlaylistContext|null, bool, array{id: string, name: string}|null}> */
    public static function contexts(): iterable
    {
        yield 'her playlist' => [new PlaylistContext('fake', 'flowing'), false, ['id' => 'p-1', 'name' => 'Flowing 2025']];
        yield 'a playlist that is not hers' => [new PlaylistContext('fake', 'theirs'), false, null];
        yield 'her playlist\'s id in another source' => [new PlaylistContext('radio', 'flowing'), false, null];
        yield 'an album, an artist or her Liked songs' => [null, true, null];
        yield 'on its own' => [null, false, null];
    }

    /** @return iterable<string, array{NowPlaying|null, array<string, mixed>}> */
    public static function played(): iterable
    {
        $hers = new PlayingItem(new TrackReference('fake', 'copper'), '', [], 0);
        $episode = new PlayingItem(null, 'Morning talk', ['Dance Radio'], 1800000);
        yield 'nothing' => [null, ['state' => 'nothing', 'in_library' => null, 'context' => 'none']];
        yield 'in a playlist' => [new NowPlaying($hers, new PositionMs(1), true, new PlaylistContext('fake', 'flowing')),
            ['state' => 'playing', 'in_library' => true, 'context' => 'playlist']];
        yield 'paused in an album' => [new NowPlaying($hers, new PositionMs(1), false, null, true), ['state' => 'paused', 'in_library' => true, 'context' => 'other']];
        yield 'on its own' => [new NowPlaying($hers, new PositionMs(1), true, null), ['state' => 'playing', 'in_library' => true, 'context' => 'none']];
        yield 'past its end: the bar is answered nothing' => [new NowPlaying($hers, new PositionMs(200000), true, null),
            ['state' => 'playing', 'in_library' => true, 'context' => 'none']];
        yield 'an episode' => [new NowPlaying($episode, new PositionMs(1), true, null, true), ['state' => 'playing', 'in_library' => false, 'context' => 'other']];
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
        };
    }

    /** Her library holds copper, 200 s long. */
    private static function library(): LibraryTrackQuery
    {
        return new class implements LibraryTrackQuery {
            public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack
            {
                return 'copper' === $externalId ? new LibraryTrack('rec-1', 'Copper Wire', ['Nordvik Collective'], '8A', 104.0, 1.0, 200000) : null;
            }
        };
    }

    /** Her playlists: flowing, of the fake source. Not $asked: a question about one fails the test. */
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
                $hers = TestUser::ID === $user->toString() && 'fake' === $source && 'flowing' === $externalId;

                return $hers ? new PlaylistSummary('p-1', 'Flowing 2025', 4, true) : null;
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
