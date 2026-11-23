<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Sync;

use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Application\Sync\SyncReport;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\UserId;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Tests\Unit\Library\InMemoryPlaylistRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class PlaylistIndexSyncTest extends TestCase
{
    private InMemoryFakeSourceStore $source;
    private InMemoryPlaylistRepository $index;
    private PlaylistIndexSync $sync;
    private UserId $user;

    protected function setUp(): void
    {
        $this->source = new InMemoryFakeSourceStore();
        $this->index = new InMemoryPlaylistRepository();
        $this->sync = new PlaylistIndexSync(new FakeMusicSource($this->source, new NullLogger()), $this->index);
        $this->user = UserId::fromString('019ab0c0-0000-7000-8000-000000000001');
    }

    #[Test]
    public function first_sync_indexes_every_playlist_of_the_source(): void
    {
        $this->source->save(new FakeSourceState([
            new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1', 't2']),
            new FakePlaylist('afterglow', 'Afterglow favourites', false, 's2', ['t3']),
        ]));

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 2, changed: 0, unchanged: 0), $report);
        self::assertSame(
            [['flowing_2025', 'Flowing 2025', 's1', true, true, 2], ['afterglow', 'Afterglow favourites', 's2', false, true, 1]],
            array_map(self::summary(...), $this->index->all()),
        );
        foreach ($this->index->all() as $playlist) {
            self::assertSame($this->user->toString(), $playlist->userId()->toString());
        }
    }

    #[Test]
    public function second_sync_changes_nothing(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1'])]));
        $this->sync->syncAll($this->user);
        $saves = $this->index->saves;

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 0, changed: 0, unchanged: 1), $report);
        self::assertSame($saves, $this->index->saves);
        self::assertCount(1, $this->index->all());
    }

    #[Test]
    public function a_new_snapshot_replaces_the_indexed_playlist_under_the_same_id(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1'])]));
        $this->sync->syncAll($this->user);
        $id = $this->index->all()[0]->id()->toString();
        $this->source->save(new FakeSourceState([new FakePlaylist('flowing_2025', 'Flowing 25', false, 's2', ['t1', 't2', 't3'])]));

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 0, changed: 1, unchanged: 0), $report);
        self::assertCount(1, $this->index->all());
        self::assertSame($id, $this->index->all()[0]->id()->toString());
        self::assertSame([['flowing_2025', 'Flowing 25', 's2', false, true, 3]], array_map(self::summary(...), $this->index->all()));
    }

    /** @return array{string, string, string, bool, bool, int} */
    private static function summary(Playlist $playlist): array
    {
        return [$playlist->reference()->externalId, $playlist->name(), $playlist->snapshot()->value, $playlist->isEditable(),
            $playlist->itemsKnown(), $playlist->trackCount()];
    }
}
