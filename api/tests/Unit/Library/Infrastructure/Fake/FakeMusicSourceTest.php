<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Tests\Support\FakeSource;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FakeMusicSourceTest extends TestCase
{
    private TestHandler $log;
    private FakeMusicSource $source;

    protected function setUp(): void
    {
        $store = new InMemoryFakeSourceStore();
        $store->save(new FakeSourceState(
            [
                new FakePlaylist('flowing_2025', 'Flowing 2025', true, 's1', [new FakeItem('t1', '2025-03-21T20:25:09+00:00'), new FakeItem('t2'), new FakeItem('t1', null)]),
                new FakePlaylist('afterglow', 'Afterglow', false, 's2', []),
            ],
            [
                new FakeTrack('t1', 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002', '2025-02', '5A', 100.88),
                FakeSource::track('t2', released: null),
            ],
            [new FakeItem('t2', '2026-10-01T08:00:00+00:00')],
        ));
        $this->log = new TestHandler();
        $this->source = new FakeMusicSource($store, new Logger('test', [$this->log]));
    }

    #[Test]
    public function lists_the_playlists_of_its_state_as_the_fake_source_and_logs_the_call(): void
    {
        self::assertEquals([
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'flowing_2025'), 'Flowing 2025', new SnapshotId('s1'), true, true, 3),
            new SourcePlaylist(new PlaylistReference(Source::Fake, 'afterglow'), 'Afterglow', new SnapshotId('s2'), false, true, 0),
        ], $this->source->playlists());
        $this->assertLogged('fake_source.playlists', ['count' => 2]);
    }

    #[Test]
    public function hands_out_the_items_of_a_playlist_in_order_with_their_details(): void
    {
        $items = $this->source->items(new PlaylistReference(Source::Fake, 'flowing_2025'));

        self::assertEquals([
            new SourceTrack(new TrackReference(Source::Fake, 't1'), 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002',
                ReleaseDate::fromSourceString('2025-02'), new \DateTimeImmutable('2025-03-21T20:25:09+00:00')),
            new SourceTrack(new TrackReference(Source::Fake, 't2'), 't2', ['Ilse Dun'], 200000, null, null, null),
            new SourceTrack(new TrackReference(Source::Fake, 't1'), 'Warm Field', ['Ilse Dun'], 301000, 'ZZFK2510002',
                ReleaseDate::fromSourceString('2025-02'), null),
        ], $items);
        $this->assertLogged('fake_source.items', ['playlist' => 'flowing_2025', 'count' => 3]);
    }

    #[Test]
    public function hands_out_the_liked_songs(): void
    {
        self::assertEquals(
            [new SourceTrack(new TrackReference(Source::Fake, 't2'), 't2', ['Ilse Dun'], 200000, null, null, new \DateTimeImmutable('2026-10-01T08:00:00+00:00'))],
            $this->source->likedSongs(),
        );
        $this->assertLogged('fake_source.liked_songs', ['count' => 1]);
    }

    #[Test]
    public function has_no_playlists_of_another_source(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The fake source has no spotify playlists.');

        $this->source->items(new PlaylistReference(Source::Spotify, 'flowing_2025'));
    }

    /** @param array<string, mixed> $context */
    private function assertLogged(string $message, array $context): void
    {
        self::assertTrue($this->log->hasRecordThatPasses(
            static fn ($record): bool => $message === $record->message && $context === $record->context,
            Level::Info,
        ), $message);
    }
}
