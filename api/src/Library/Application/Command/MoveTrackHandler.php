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
 * As InsertTrackHandler: check in the index, check the source (ensureCurrent), move in the source, record it with the
 * source's new snapshot, all of it holding the playlist's lock. A move to its own place asks the source nothing.
 */
final readonly class MoveTrackHandler
{
    public function __construct(
        private CurrentUser $user,
        private PlaylistRepository $playlists,
        private MusicSource $source,
        private PlaylistIndexSync $sync,
        private PlaylistLock $lock,
    ) {
    }

    public function __invoke(MoveTrack $command): void
    {
        $id = PlaylistId::fromString($command->playlistId);
        $this->lock->holding($id, function () use ($command, $id): void {
            $playlist = $this->playlists->get($this->user->id(), $id);
            $from = new Position($command->from);
            $to = new Position($command->to);
            $track = new TrackReference(Source::from($command->source), $command->reference);
            $playlist->assertCanMove($from, $to, $track, new SnapshotId($command->snapshotId));
            if ($command->from === $command->to) {
                return;
            }

            $this->sync->ensureCurrent($playlist);

            try {
                $snapshot = $this->source->move($playlist->reference(), $from, $to);
            } catch (ChangeRefused $refused) {
                $this->sync->syncOne($playlist);

                throw $refused;
            }

            $playlist->moved($from, $to, $snapshot);
            $this->playlists->save($playlist);
        });
    }
}
