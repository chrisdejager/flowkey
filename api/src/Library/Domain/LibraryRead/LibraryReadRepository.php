<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

use App\Shared\Domain\UserId;

interface LibraryReadRepository
{
    public function nextId(): LibraryReadId;

    /** @throws UnknownLibraryRead */
    public function get(LibraryReadId $id): LibraryRead;

    /**
     * The read as the database holds it now (not as this process last loaded it), its row locked until the transaction
     * ends: another process may have finished it meanwhile (a request taking it over as stalled). Inside a transaction only.
     *
     * @throws UnknownLibraryRead
     */
    public function getLocked(LibraryReadId $id): LibraryRead;

    /** Stores a new read, unless another read of the user is queued, running or waiting: false then, and nothing is stored. */
    public function add(LibraryRead $read): bool;

    /**
     * The user's read that is queued, running or waiting, if any.
     *
     * @phpstan-impure
     */
    public function active(UserId $user): ?LibraryRead;

    /** The user's read queued last, whatever its state; null before the DJ's first. */
    public function latest(UserId $user): ?LibraryRead;

    /** Whether a read of the user is done: the DJ's library has been read at least once. */
    public function hasFinishedOnce(UserId $user): bool;

    /** A read saved done or failed keeps no listing of the DJ's playlists any more. */
    public function save(LibraryRead $read): void;
}
