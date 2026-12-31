<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Query\PlaylistPage;
use App\Library\Application\Query\PlaylistSummary;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Source;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\Query\DbalPlaylistsQuery;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;

final class DbalPlaylistsQueryTest extends DatabaseTestCase
{
    #[Test]
    public function a_page_of_the_users_playlists_in_the_djs_library_s_order_with_the_total(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026', trackCount: 3));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'afterglow', 'afterglow favourites', trackCount: 0, editable: false));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'chaos', 'Chaos 2026', trackCount: 4));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Another user', user: self::OTHER_USER));
        $this->place('stilte', 0);
        $this->place('chaos', 1);
        $this->place('other', 0);

        $query = new DbalPlaylistsQuery($this->connection());

        self::assertEquals(new PlaylistPage([
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000001', 'Stilte 2026', 3, true),
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000003', 'Chaos 2026', 4, true),
        ], 3), $query->page(self::user(), '', 0, 2));
        self::assertEquals(new PlaylistPage([
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000002', 'afterglow favourites', 0, false),
        ], 3), $query->page(self::user(), '', 2, 2));
        self::assertEquals(new PlaylistPage([], 3), $query->page(self::user(), '', 3, 2));
    }

    #[Test]
    public function playlists_without_a_place_come_last_by_name_ignoring_case(): void
    {
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'afterglow', 'afterglow favourites'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'chaos', 'Chaos 2026'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'zen', 'Zen'));
        $this->place('zen', 7);

        $page = new DbalPlaylistsQuery($this->connection())->page(self::user(), '', 0, 20);

        self::assertSame(['Zen', 'afterglow favourites', 'Chaos 2026', 'Stilte 2026'], array_map(static fn (PlaylistSummary $playlist): string => $playlist->name, $page->items));
    }

    #[Test]
    public function same_names_in_a_fixed_order(): void
    {
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'b', 'Stilte'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'a', 'Stilte'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'c', 'Stilte'));

        $page = new DbalPlaylistsQuery($this->connection())->page(self::user(), '', 0, 20);

        self::assertSame(
            ['019ab0c0-1111-7000-8000-000000000001', '019ab0c0-1111-7000-8000-000000000002', '019ab0c0-1111-7000-8000-000000000003'],
            array_map(static fn (PlaylistSummary $playlist): string => $playlist->id, $page->items),
        );
    }

    #[Test]
    public function a_search_finds_the_name_anywhere_ignoring_case_in_the_djs_library_s_order_and_counts_the_hits(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'flowing', 'Flowing 2026'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'staccato', 'STILTE extra'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Stilte too', user: self::OTHER_USER));
        $this->place('staccato', 0);
        $this->place('stilte', 1);
        $query = new DbalPlaylistsQuery($this->connection());

        $page = $query->page(self::user(), 'stilte', 0, 1);

        self::assertSame(2, $page->total);
        self::assertSame(['STILTE extra'], array_map(static fn (PlaylistSummary $playlist): string => $playlist->name, $page->items));
        self::assertSame(['Stilte 2026'], array_map(static fn (PlaylistSummary $playlist): string => $playlist->name, $query->page(self::user(), 'Ilt', 1, 1)->items));
        self::assertEquals(new PlaylistPage([], 0), $query->page(self::user(), 'nowhere', 0, 20));
    }

    #[Test]
    public function a_search_takes_like_wildcards_literally(): void
    {
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'a', '100% Stilte'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'b', '100 Stilte'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000003', 'c', 'set_2026'));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'd', 'set 2026'));
        $query = new DbalPlaylistsQuery($this->connection());

        self::assertSame(1, $query->page(self::user(), '0%', 0, 20)->total);
        self::assertSame(1, $query->page(self::user(), 't_2', 0, 20)->total);
    }

    #[Test]
    public function the_djs_playlists_by_id_in_the_order_asked_leaving_out_what_is_not_the_djs(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026', trackCount: 3));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000002', 'afterglow', 'afterglow favourites', trackCount: 0, editable: false));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Another user', user: self::OTHER_USER));

        $playlists = new DbalPlaylistsQuery($this->connection())->byIds(self::user(), [
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000002'),
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000004'),
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000009'),
            PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'),
        ]);

        self::assertEquals([
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000002', 'afterglow favourites', 0, false),
            new PlaylistSummary('019ab0c0-1111-7000-8000-000000000001', 'Stilte 2026', 3, true),
        ], $playlists);
        self::assertSame([], new DbalPlaylistsQuery($this->connection())->byIds(self::user(), []));
    }

    #[Test]
    public function a_playlist_of_the_djs_by_its_source_reference(): void
    {
        new DoctrinePlaylistRepository($this->entityManager())->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026'));

        $reference = new DbalPlaylistsQuery($this->connection())->reference(UserId::fromString(TestUser::ID), PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000001'));

        self::assertEquals(new PlaylistReference(Source::Fake, 'stilte'), $reference);
    }

    #[Test]
    public function another_users_playlist_is_unknown(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        new DoctrinePlaylistRepository($this->entityManager())->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Another user', user: self::OTHER_USER));

        $this->expectException(UnknownPlaylist::class);

        new DbalPlaylistsQuery($this->connection())->reference(UserId::fromString(TestUser::ID), PlaylistId::fromString('019ab0c0-1111-7000-8000-000000000004'));
    }

    /** What the player bar shows of the playlist Spotify plays from: one of the DJ's that Flowkey read, else nothing. */
    #[Test]
    public function a_playlist_of_the_djs_by_its_source_reference_only_when_flowkey_read_it_for_the_dj(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $repository = new DoctrinePlaylistRepository($this->entityManager());
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000001', 'stilte', 'Stilte 2026', trackCount: 3, editable: false));
        $repository->save(self::playlist('019ab0c0-1111-7000-8000-000000000004', 'other', 'Another user', user: self::OTHER_USER));
        $query = new DbalPlaylistsQuery($this->connection());

        self::assertEquals(new PlaylistSummary('019ab0c0-1111-7000-8000-000000000001', 'Stilte 2026', 3, false), $query->byReference(self::user(), 'fake', 'stilte'));
        self::assertNull($query->byReference(self::user(), 'fake', 'other'));
        self::assertNull($query->byReference(self::user(), 'fake', 'unknown'));
        self::assertNull($query->byReference(self::user(), 'spotify', 'stilte'));
        self::assertNull($query->byReference(self::user(), 'radio', 'stilte'));
    }

    private function place(string $externalId, int $place): void
    {
        $this->connection()->executeStatement('UPDATE playlist SET source_position = :place WHERE external_id = :external', ['place' => $place, 'external' => $externalId]);
    }

    private static function user(): UserId
    {
        return UserId::fromString(TestUser::ID);
    }
}
