<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\PlaylistLock;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * As InsertTrackHandler: check in the index, check the source (ensureCurrent), remove in the source, record it with
 * the source's new snapshot, all of it holding the playlist's lock.
 */
final readonly class RemoveTrackHandler
{
    public function __construct(
        private CurrentUser $user,
        private PlaylistRepository $playlists,
        private MusicSource $source,
        private PlaylistIndexSync $sync,
        private PlaylistLock $lock,
    ) {
    }

    public function __invoke(RemoveTrack $command): void
    {
        $id = PlaylistId::fromString($command->playlistId);
        $this->lock->holding($id, function () use ($command, $id): void {
            $playlist = $this->playlists->get($this->user->id(), $id);
            $at = new Position($command->position);
            $track = new TrackReference(Source::from($command->source), $command->reference);
            $expected = new SnapshotId($command->snapshotId);
            $playlist->assertCanRemove($at, $track, $expected);

            $this->sync->ensureCurrent($playlist);

            try {
                $snapshot = $this->source->remove($playlist->reference(), $at, $track, $expected);
            } catch (ChangeRefused $refused) {
                $this->sync->syncOne($playlist);

                throw $refused;
            }

            $playlist->removed($at, $snapshot);
            $this->playlists->save($playlist);
        });
    }
}
