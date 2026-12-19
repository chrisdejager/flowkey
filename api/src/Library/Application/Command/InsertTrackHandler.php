<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\PlaylistLock;
use App\Library\Application\Sync\FoundOnStore;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Application\Sync\RecordingStore;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * The source first, then the index (architecture, decision 5): check in the index, check that the source still holds
 * what the index holds (ensureCurrent: else reloaded and 409 playlist_changed), insert in the source, record it in the
 * index with the source's new snapshot. A refused change reloads the playlist from the source, so the index equals it
 * again, and answers 409 change_refused. All of it holds the playlist's lock: a second change to it (a double click,
 * another tab) waits, then checks against the playlist as this one left it.
 */
final readonly class InsertTrackHandler
{
    public function __construct(
        private CurrentUser $user,
        private PlaylistRepository $playlists,
        private MusicSource $source,
        private PlaylistIndexSync $sync,
        private RecordingStore $recordings,
        private FoundOnStore $foundOn,
        private PlaylistLock $lock,
    ) {
    }

    public function __invoke(InsertTrack $command): void
    {
        $id = PlaylistId::fromString($command->playlistId);
        $this->lock->holding($id, function () use ($command, $id): void {
            $user = $this->user->id();
            $playlist = $this->playlists->get($user, $id);
            $at = new Position($command->position);
            $track = new TrackReference(Source::from($command->source), $command->reference);
            $playlist->assertCanInsert($at, $track, new SnapshotId($command->snapshotId));
            // The UI only offers tracks of the index (Liked songs, items); anything else is a client bug, refused before
            // the source sees it, since the index could not hold it (playlist_item references source_reference).
            $recording = $this->recordings->byReference($track)
                ?? throw new \LogicException(\sprintf('Track %s of %s is not in the index.', $track->externalId, $track->source->value));

            $this->sync->ensureCurrent($playlist);

            try {
                $snapshot = $this->source->insert($playlist->reference(), $at, $track);
            } catch (ChangeRefused $refused) {
                $this->sync->syncOne($playlist);

                throw $refused;
            }

            $addedAt = new \DateTimeImmutable();
            $playlist->inserted($at, $track, $addedAt, $snapshot);
            $this->playlists->save($playlist);
            $this->foundOn->recordEarliest($user, [$recording->toString() => $addedAt]);
        });
    }
}
