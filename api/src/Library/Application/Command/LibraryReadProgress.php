<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Sync\ReadProgress;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use Psr\Clock\ClockInterface;

/**
 * Writes a step's progress to its read right away, after each playlist's own transaction, so GET /api/sync shows
 * committed numbers. The read is loaded each time: the sync clears the unit of work after every playlist. A read
 * that was taken over meanwhile refuses (ReadFinished), which ends the step.
 */
final readonly class LibraryReadProgress implements ReadProgress
{
    public function __construct(private LibraryReadRepository $reads, private LibraryReadId $id, private ClockInterface $clock)
    {
    }

    public function listed(int $playlists): void
    {
        $this->update(fn (LibraryRead $read) => $read->listed($playlists, $this->clock->now()));
    }

    public function playlistsRead(int $count): void
    {
        $this->update(fn (LibraryRead $read) => $read->playlistsRead($count, $this->clock->now()));
    }

    public function likedSongsRead(): void
    {
        $this->update(fn (LibraryRead $read) => $read->likedSongsRead($this->clock->now()));
    }

    /** @param \Closure(LibraryRead): void $change */
    private function update(\Closure $change): void
    {
        $read = $this->reads->get($this->id);
        $change($read);
        $this->reads->save($read);
    }
}
