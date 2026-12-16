<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

use App\Shared\Domain\UserId;

/**
 * One read of her whole library from the source (a row of sync_run): queued by her first login or by "Refresh", read
 * by the worker in steps, then done or failed. At most one per user is queued or running (the index sync_run_active).
 * It keeps its progress (playlists read of all, Liked songs) and when it last moved: a read that has not moved for
 * STALLS_AFTER_SECONDS has stalled (its worker died and its message is gone), and the next request takes it over.
 */
final class LibraryRead
{
    /**
     * Longer than the transport's redeliver_timeout (5 minutes), so a step cut off is handed to the next worker before
     * its read counts as stalled. A step writes its progress after every playlist; it moves no more for at most the
     * waits for a busy source on one call (three of at most 60 s) plus the call and that playlist's transaction, so a
     * read whose step is still running is not taken over unless something hangs. The fill at the end writes nothing
     * (a known gap for phase 3's provider).
     */
    public const int STALLS_AFTER_SECONDS = 600;

    /** The error of a read the source stopped because it no longer accepts her login: her next login reads again. */
    public const string LOGIN_REQUIRED = 'login_required';

    private ReadState $state = ReadState::Queued;
    private ?\DateTimeImmutable $startedAt = null;
    private ?\DateTimeImmutable $finishedAt = null;
    /** A code (source_error, source_busy, stalled, login_required), never content from the source. */
    private ?string $error = null;
    /** Null until the first step has listed her playlists. */
    private ?int $playlistsTotal = null;
    private int $playlistsDone = 0;
    private bool $likedSongsDone = false;
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        private readonly LibraryReadId $id,
        private readonly UserId $userId,
        private readonly ReadTrigger $trigger,
        private readonly \DateTimeImmutable $queuedAt,
    ) {
        $this->updatedAt = $queuedAt;
    }

    public static function queued(LibraryReadId $id, UserId $user, ReadTrigger $trigger, \DateTimeImmutable $now): self
    {
        return new self($id, $user, $trigger, $now);
    }

    /** The worker begins the read, or goes on with it in a next step (or after a redelivery). */
    public function started(\DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        if (ReadState::Queued === $this->state) {
            $this->state = ReadState::Running;
            $this->startedAt = $now;
        }
        $this->updatedAt = $now;
    }

    /** A step listed her playlists: every step does, so the total follows a playlist she added or deleted meanwhile. */
    public function listed(int $playlists, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->playlistsTotal = $playlists;
        $this->playlistsDone = min($this->playlistsDone, $playlists);
        $this->updatedAt = $now;
    }

    /**
     * The first $count playlists of the listing are read. A next step walks the playlists read before again (they are
     * skipped, as their snapshot is current), so the count only moves forward, and never past the total.
     */
    public function playlistsRead(int $count, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->playlistsDone = min(max($this->playlistsDone, $count), $this->playlistsTotal ?? 0);
        $this->updatedAt = $now;
    }

    public function likedSongsRead(\DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->likedSongsDone = true;
        $this->updatedAt = $now;
    }

    public function done(\DateTimeImmutable $now): void
    {
        if (ReadState::Running !== $this->state) {
            $this->refuseWhenFinished();
            throw new ReadFinished(\sprintf('Library read %s has not started.', $this->id->toString()));
        }
        $this->state = ReadState::Done;
        $this->finishedAt = $now;
        $this->updatedAt = $now;
    }

    public function failed(string $code, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->state = ReadState::Failed;
        $this->error = $code;
        $this->finishedAt = $now;
        $this->updatedAt = $now;
    }

    public function isFinished(): bool
    {
        return null !== $this->finishedAt;
    }

    /** Stopped because the source no longer accepts her login: her next login reads again (QueueLibraryReadHandler). */
    public function waitsForLogin(): bool
    {
        return self::LOGIN_REQUIRED === $this->error;
    }

    /** Queued or running, but not moved for longer than STALLS_AFTER_SECONDS. */
    public function hasStalled(\DateTimeImmutable $now): bool
    {
        return !$this->isFinished() && $now->getTimestamp() - $this->updatedAt->getTimestamp() > self::STALLS_AFTER_SECONDS;
    }

    public function id(): LibraryReadId
    {
        return $this->id;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function trigger(): ReadTrigger
    {
        return $this->trigger;
    }

    public function state(): ReadState
    {
        return $this->state;
    }

    public function queuedAt(): \DateTimeImmutable
    {
        return $this->queuedAt;
    }

    public function startedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function finishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function playlistsTotal(): ?int
    {
        return $this->playlistsTotal;
    }

    public function playlistsDone(): int
    {
        return $this->playlistsDone;
    }

    public function likedSongsDone(): bool
    {
        return $this->likedSongsDone;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function refuseWhenFinished(): void
    {
        if ($this->isFinished()) {
            throw new ReadFinished(\sprintf('Library read %s is finished already.', $this->id->toString()));
        }
    }
}
