<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use Psr\Log\LoggerInterface;

/**
 * The music source of phase 1: a real adapter of the port, on a FakeSourceStore. Every call is logged at info
 * (fake_source.*), so a session's log shows what Spotify would have received.
 */
final readonly class FakeMusicSource implements MusicSource
{
    public function __construct(private FakeSourceStore $store, private LoggerInterface $logger)
    {
    }

    public function playlists(): array
    {
        $playlists = array_map(static fn (FakePlaylist $playlist): SourcePlaylist => new SourcePlaylist(
            new PlaylistReference(Source::Fake, $playlist->id),
            $playlist->name,
            new SnapshotId($playlist->snapshot),
            $playlist->editable,
            true, // the fake holds the items of every playlist
            \count($playlist->tracks),
        ), $this->store->load()->playlists);

        $this->logger->info('fake_source.playlists', ['count' => \count($playlists)]);

        return $playlists;
    }
}
