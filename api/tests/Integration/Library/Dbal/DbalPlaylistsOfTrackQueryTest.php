<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Query\PlaylistOfTrackView;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\Query\DbalPlaylistsOfTrackQuery;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\Worker;
use PHPUnit\Framework\Attributes\Test;

final class DbalPlaylistsOfTrackQueryTest extends DatabaseTestCase
{
    private UserId $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = UserId::fromString(TestUser::ID);
    }

    #[Test]
    public function alphabetical_with_first_position_and_track_count(): void
    {
        $this->given([
            'set' => ['a', 'x'],
            'perjantai' => ['p', 'q', 'r', 'a', 'a'],
            'flowing' => ['a'],
            'Favourites' => ['x', 'y', 'a'],
            'other' => ['x'],
        ]);

        self::assertEquals([
            new PlaylistOfTrackView($this->id('Favourites'), 'Favourites', 2, 2, 3),
            new PlaylistOfTrackView($this->id('flowing'), 'flowing', 0, 0, 1),
            new PlaylistOfTrackView($this->id('perjantai'), 'perjantai', 3, 3, 5),
        ], $this->at('set', 0), 'ignoring case; the first position of a track that is there twice; the source playlist is left out');
    }

    #[Test]
    public function the_same_recording_under_another_id_counts(): void
    {
        $this->given(['set' => ['a'], 'old' => ['a-old'], 'unrelated' => ['b']], ['a-old' => 'ZZ1', 'a' => 'ZZ1']);

        self::assertEquals([new PlaylistOfTrackView($this->id('old'), 'old', 0, 0, 1)], $this->at('set', 0));
    }

    #[Test]
    public function the_position_the_dj_sees_counts_the_other_entries_before_the_track(): void
    {
        $this->given(['set' => ['a'], 'with_intro' => ['b', 'a', 'a']], otherEntries: ['with_intro' => [0, 2]]);

        self::assertEquals([new PlaylistOfTrackView($this->id('with_intro'), 'with_intro', 1, 3, 5)], $this->at('set', 0));
    }

    #[Test]
    public function empty_when_only_in_source(): void
    {
        $this->given(['set' => ['j'], 'other' => ['x']]);

        self::assertSame([], $this->at('set', 0));
    }

    #[Test]
    public function not_the_playlists_of_someone_else(): void
    {
        $this->given(['set' => ['a'], 'mine' => ['a']]);
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->connection()->update('playlist', ['user_id' => self::OTHER_USER], ['external_id' => 'mine']);

        self::assertSame([], $this->at('set', 0));
    }

    #[Test]
    public function an_unknown_playlist_or_position_is_refused(): void
    {
        $this->given(['set' => ['a']]);
        $query = new DbalPlaylistsOfTrackQuery($this->connection());

        $this->expectException(NoItemAtPosition::class);
        try {
            $query->at(UserId::fromString(self::OTHER_USER), PlaylistId::fromString($this->id('set')), new Position(0));
            self::fail('someone else\'s playlist is unknown');
        } catch (UnknownPlaylist) {
            $query->at($this->user, PlaylistId::fromString($this->id('set')), new Position(1));
        }
    }

    /** @return list<PlaylistOfTrackView> */
    private function at(string $playlist, int $position): array
    {
        return new DbalPlaylistsOfTrackQuery($this->connection())->at($this->user, PlaylistId::fromString($this->id($playlist)), new Position($position));
    }

    private function id(string $externalId): string
    {
        $id = $this->connection()->fetchOne('SELECT id FROM playlist WHERE external_id = :id', ['id' => $externalId]);
        self::assertIsString($id, $externalId);

        return $id;
    }

    /**
     * Syncs playlists by id (their name is the id) with these tracks, each with a title of its own.
     *
     * @param array<string, list<string>> $playlists
     * @param array<string, string>       $isrcs        by track id, to give two ids one recording
     * @param array<string, list<int>>    $otherEntries by playlist id: where local files sit among its entries
     */
    private function given(array $playlists, array $isrcs = [], array $otherEntries = []): void
    {
        $ids = array_values(array_unique(array_merge(...array_values($playlists))));
        $store = self::getContainer()->get(FakeSourceStore::class);
        $sync = self::getContainer()->get(PlaylistIndexSync::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertInstanceOf(PlaylistIndexSync::class, $sync);
        $store->save(new FakeSourceState(
            array_map(static function (string $id, array $tracks) use ($otherEntries): FakePlaylist {
                $items = FakeSource::items($tracks);
                foreach ($otherEntries[$id] ?? [] as $at) {
                    array_splice($items, $at, 0, [FakeItem::localFile('Intro.mp3')]);
                }

                return new FakePlaylist($id, $id, true, 's-'.$id, $items);
            }, array_keys($playlists), $playlists),
            array_map(static fn (string $id) => FakeSource::track($id, isrc: $isrcs[$id] ?? null), $ids),
            [],
        ));
        $sync->syncAll($this->user);
        Worker::run(self::getContainer());
    }
}
