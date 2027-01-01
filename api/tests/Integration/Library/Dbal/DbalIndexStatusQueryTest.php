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
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @return iterable<string, array{string, string, ?string}> the row's SET, then the state and resumesAt shown */
    public static function lookups(): iterable
    {
        yield 'idle' => ["state = 'idle'", 'idle', null];
        yield 'queued' => ["state = 'queued', updated_at = now()", 'looking_up', null];
        yield 'running' => ["state = 'running', updated_at = now()", 'looking_up', null];
        yield 'waiting' => ["state = 'waiting', wait_reason = 'source_busy', resumes_at = '2099-01-01T14:30:00+02:00'", 'waiting', '2099-01-01T12:30:00Z'];
        yield 'stalled' => ["state = 'running', updated_at = now() - interval '11 minutes'", 'idle', null];
        yield 'stalled after its wait' => ["state = 'waiting', wait_reason = 'source_down', resumes_at = now() - interval '11 minutes'", 'idle', null];
    }

    #[Test]
    #[DataProvider('lookups')]
    public function says_where_the_key_and_bpm_lookup_is(string $set, string $state, ?string $resumesAt): void
    {
        $this->connection()->executeStatement("UPDATE audio_lookup SET $set");

        $lookup = $this->indexStatus()->lookup;

        self::assertSame($state, $lookup->state);
        self::assertSame($resumesAt, $lookup->resumesAt);
    }

    private function indexStatus(): IndexStatusView
    {
        return new DbalIndexStatusQuery($this->connection())->forUser(UserId::fromString(TestUser::ID));
    }
}
