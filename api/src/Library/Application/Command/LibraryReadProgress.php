<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Sync\LibraryReadListing;
use App\Library\Application\Sync\ReadProgress;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Shared\Application\Transaction;
use Psr\Clock\ClockInterface;

/**
 * A read the worker runs in steps: its listing is kept in the database (LibraryReadListing), each page together with
 * the read's count and next offset, and its progress is written to the read right away, after each playlist's own
 * transaction, so GET /api/sync shows committed numbers and a next step goes on where this one stopped. The read is
 * loaded each time: the sync clears the unit of work after every playlist, and a page loads it afresh with its row
 * locked. A read that was taken over meanwhile refuses (ReadFinished), which ends the step.
 */
final readonly class LibraryReadProgress implements ReadProgress
{
    public function __construct(
        private LibraryReadRepository $reads,
        private LibraryReadListing $listing,
        private Transaction $transaction,
        private LibraryReadId $id,
        private ClockInterface $clock,
    ) {
    }

    public function listingOffset(): ?int
    {
        $read = $this->reads->get($this->id);

        return $read->listingWhole() ? null : $read->listingOffset();
    }

    public function listedPage(SourcePlaylistPage $page): void
    {
        $this->transaction->run(function () use ($page): void {
            // Afresh and locked: no clear of the unit of work comes between two pages, and a request may have taken the
            // read over meanwhile; its listing must not be written onto a finished run.
            $read = $this->reads->getLocked($this->id);
            $from = $read->playlistsListed();
            $read->listedPage(\count($page->playlists), $page->nextOffset, $this->clock->now());
            $this->reads->save($read);
            $this->listing->keep($this->id, $from, $page->playlists);
        });
    }

    public function playlistsTotal(): int
    {
        return $this->reads->get($this->id)->playlistsTotal()
            ?? throw new \LogicException(\sprintf('The listing of library read %s is not whole yet.', $this->id->toString()));
    }

    public function toRead(): iterable
    {
        return $this->listing->from($this->id, $this->reads->get($this->id)->playlistsDone());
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
