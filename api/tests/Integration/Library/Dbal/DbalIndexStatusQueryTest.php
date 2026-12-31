<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Query\IndexStatusView;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\Query\DbalIndexStatusQuery;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\Worker;
use PHPUnit\Framework\Attributes\Test;

final class DbalIndexStatusQueryTest extends DatabaseTestCase
{
    #[Test]
    public function an_empty_index_counts_nothing(): void
    {
        $status = $this->indexStatus();

        self::assertSame(0, $status->tracks);
        self::assertSame(0, $status->withKeyAndBpm);
    }

    #[Test]
    public function counts_each_recording_of_the_djs_playlists_and_liked_songs_once_and_those_with_a_key_and_bpm(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $store = self::getContainer()->get(FakeSourceStore::class);
        $sync = self::getContainer()->get(PlaylistIndexSync::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertInstanceOf(PlaylistIndexSync::class, $sync);
        $tracks = [FakeSource::track('a'), FakeSource::track('b', key: null, bpm: null), FakeSource::track('c'), FakeSource::track('d')];

        // The DJ's: a and b in a playlist, b and c liked (b once, a without a liked song counts too).
        $store->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))], $tracks, FakeSource::items(['b', 'c'])));
        $sync->syncAll(UserId::fromString(TestUser::ID));
        Worker::run(self::getContainer());
        // Someone else's: d, which is not the DJ's.
        $store->save(new FakeSourceState([new FakePlaylist('other', 'Other', true, 's2', FakeSource::items(['d']))], $tracks));
        $sync->syncAll(UserId::fromString(self::OTHER_USER));
        Worker::run(self::getContainer());

        $status = $this->indexStatus();

        self::assertSame(3, $status->tracks);
        self::assertSame(2, $status->withKeyAndBpm, 'a and c; b has no key');
    }

    private function indexStatus(): IndexStatusView
    {
        return new DbalIndexStatusQuery($this->connection())->forUser(UserId::fromString(TestUser::ID));
    }
}
