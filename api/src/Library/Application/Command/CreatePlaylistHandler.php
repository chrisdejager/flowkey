<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\PlaylistLock;
use App\Library\Domain\Playlist\InvalidPlaylistName;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;

/**
 * The source first, then the index, as for every change. Both happen while nobody else adds a playlist to the DJ's
 * index (PlaylistLock::adding): the same command again (a double click, a retry when this answer got lost) waits and
 * then finds the playlist, and a library read that lists it already does not index it under an id of its own. When the
 * source made the playlist but its answer never came, the index does not have it, and the same command again makes a
 * second one.
 */
final readonly class CreatePlaylistHandler
{
    public function __construct(
        private CurrentUser $user,
        private PlaylistRepository $playlists,
        private MusicSource $source,
        private PlaylistLock $lock,
    ) {
    }

    /** @throws InvalidPlaylistName|ChangeRefused */
    public function __invoke(CreatePlaylist $command): void
    {
        $user = $this->user->id();
        $id = PlaylistId::fromString($command->playlistId);
        $this->lock->adding($user, function () use ($command, $user, $id): void {
            if (null !== $this->playlists->find($user, $id)) {
                return; // the same create again: it is there
            }
            $name = new PlaylistName($command->name);
            $created = $this->source->create($name);
            $this->playlists->save(Playlist::createdEmpty($id, $user, $created->reference, $name, $created->snapshot));
        });
    }
}
