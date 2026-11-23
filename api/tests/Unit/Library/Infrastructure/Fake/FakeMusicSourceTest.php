<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeMusicSourceTest extends TestCase
{
    #[Test]
    public function lists_the_playlists_of_its_state_as_the_fake_source_and_logs_the_call(): void
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState([
            new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', ['t1', 't2', 't1']),
            new FakePlaylist('afterglow', 'Afterglow', false, 's2', []),
        ]));
        $log = new TestHandler();

        $playlists = new FakeMusicSource($store, new Logger('test', [$log]))->playlists();

        self::assertEquals([
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'flowing_2025'), 'Flowing 2025', new SnapshotId('s1'), true, true, 3),
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'afterglow'), 'Afterglow', new SnapshotId('s2'), false, true, 0),
        ], $playlists);
        self::assertTrue($log->hasRecordThatPasses(
            static fn ($record): bool => 'fake_source.playlists' === $record->message && ['count' => 2] === $record->context,
            Level::Info,
        ));
    }
}
