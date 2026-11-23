<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library;

use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\UserId;

/** For unit tests of the application layer; DoctrinePlaylistRepositoryTest pins the real one to the same behaviour. */
final class InMemoryPlaylistRepository implements PlaylistRepository
{
    /** @var array<string, Playlist> */
    private array $playlists = [];
    public int $saves = 0;
    private int $nextId = 0;

    public function nextId(): PlaylistId
    {
        return PlaylistId::fromString(\sprintf('019ab0c0-2222-7000-8000-%012d', ++$this->nextId));
    }

    public function byReference(UserId $user, PlaylistReference $reference): ?Playlist
    {
        foreach ($this->playlists as $playlist) {
            if ($playlist->userId()->toString() === $user->toString() && $playlist->reference() == $reference) {
                return $playlist;
            }
        }

        return null;
    }

    public function save(Playlist $playlist): void
    {
        $this->playlists[$playlist->id()->toString()] = clone $playlist;
        ++$this->saves;
    }

    /** @return list<Playlist> */
    public function all(): array
    {
        return array_values($this->playlists);
    }
}
