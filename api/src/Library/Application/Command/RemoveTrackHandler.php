<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/** As InsertTrackHandler: check in the index, remove in the source, record it with the source's new snapshot. */
final readonly class RemoveTrackHandler
{
    public function __construct(
        private CurrentUser $user,
        private PlaylistRepository $playlists,
        private MusicSource $source,
        private PlaylistIndexSync $sync,
    ) {
    }

    public function __invoke(RemoveTrack $command): void
    {
        $user = $this->user->id();
        $playlist = $this->playlists->get($user, PlaylistId::fromString($command->playlistId));
        $at = new Position($command->position);
        $track = new TrackReference(Source::from($command->source), $command->reference);
        $expected = new SnapshotId($command->snapshotId);
        $playlist->assertCanRemove($at, $track, $expected);

        try {
            $snapshot = $this->source->remove($playlist->reference(), $at, $track, $expected);
        } catch (ChangeRefused $refused) {
            $this->sync->syncOne($user, $playlist->reference());

            throw $refused;
        }

        $playlist->removed($at, $snapshot);
        $this->playlists->save($playlist);
    }
}
