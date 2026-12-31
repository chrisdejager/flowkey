<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

use App\Shared\Domain\UserId;

/**
 * One read of the DJ's whole library from the source (a row of sync_run): queued by their first login or by "Refresh",
 * read by the worker in steps, then done or failed. At most one per user is queued, running or waiting (the index
 * sync_run_active). It lists the DJ's playlists once, page by page (listedPage; the listing itself is kept next to it, in sync_run_playlist), then reads
 * them. It keeps its progress (playlists listed, then read of all, Liked songs) and when it last moved: a read that has
 * not moved for STALLS_AFTER_SECONDS has stalled (its worker died and its message is gone), and the next request takes
 * it over. When the source asks Flowkey to wait longer than a step waits (Spotify's Retry-After), the read waits until
 * the moment it named (waitUntil), with its next step queued for then; it is active meanwhile, and stalls only
 * STALLS_AFTER_SECONDS after that moment.
 */
final class LibraryRead
{
    /**
     * Longer than the transport's redeliver_timeout (5 minutes), so a step cut off is handed to the next worker before
     * its read counts as stalled. A step writes its progress after every playlist; it moves no more for at most the
     * waits for a busy source on one call (three of at most 60 s) plus the call and that playlist's transaction, so a
     * read whose step is still running is not taken over unless something hangs. Key and BPM are looked up after the
     * read, in steps of their own (LookUpAudioFeaturesHandler), so they never hold a read's step.
     */
    public const int STALLS_AFTER_SECONDS = 600;

    /** The error of a read the source stopped because it no longer accepts the DJ's login: their next login reads again. */
    public const string LOGIN_REQUIRED = 'login_required';

    private ReadState $state = ReadState::Queued;
    private ?\DateTimeImmutable $startedAt = null;
    private ?\DateTimeImmutable $finishedAt = null;
    /** When a waiting read goes on; null in every other state. */
    private ?\DateTimeImmutable $resumesAt = null;
    /** Set exactly while it waits, as resumesAt. */
    private ?WaitReason $waitReason = null;
    /** A code (source_error, source_busy, stalled, login_required), never content from the source. */
    private ?string $error = null;
    /** Where the listing of the DJ's playlists goes on in the source (0: the first page), until it is whole. */
    private int $listingOffset = 0;
    /** How many playlists the pages listed so far hold. */
    private int $playlistsListed = 0;
    /** Null until the listing is whole: then the number it holds. */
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

    /** The worker begins the read, or goes on with it in a next step (after a wait, or after a redelivery). */
    public function started(\DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->startedAt ??= $now;
        $this->state = ReadState::Running;
        $this->resumesAt = null;
        $this->waitReason = null;
        $this->updatedAt = $now;
    }

    /**
     * The source asks Flowkey to wait until $resumesAt, or the reads' budget has room again then: the read pauses, and its
     * next step is queued for then.
     */
    public function waitUntil(\DateTimeImmutable $resumesAt, WaitReason $reason, \DateTimeImmutable $now): void
    {
        $this->refuseUnlessRunning();
        $this->state = ReadState::Waiting;
        $this->resumesAt = $resumesAt;
        $this->waitReason = $reason;
        $this->updatedAt = $now;
    }

    /**
     * A page of the DJ's playlists is listed (and kept with the read): $playlists more, and where the next page starts in the
     * source; on the last page ($nextOffset null) the listing is whole and its count is the total. A read lists once,
     * over as many steps as it takes, so what changes in the source meanwhile is seen by the next read.
     */
    public function listedPage(int $playlists, ?int $nextOffset, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        if ($this->listingWhole()) {
            throw new \LogicException(\sprintf('The listing of library read %s is whole already.', $this->id->toString()));
        }
        $this->playlistsListed += $playlists;
        $this->listingOffset = $nextOffset ?? $this->listingOffset;
        if (null === $nextOffset) {
            $this->playlistsTotal = $this->playlistsListed;
        }
        $this->updatedAt = $now;
    }

    /**
     * The first $count playlists of the listing are read. A step handed out again may report a lower count than the read
     * got to, so the count only moves forward, and never past the total.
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
        $this->refuseUnlessRunning();
        $this->state = ReadState::Done;
        $this->finishedAt = $now;
        $this->updatedAt = $now;
    }

    public function failed(string $code, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->state = ReadState::Failed;
        $this->error = $code;
        $this->resumesAt = null;
        $this->waitReason = null;
        $this->finishedAt = $now;
        $this->updatedAt = $now;
    }

    public function isFinished(): bool
    {
        return null !== $this->finishedAt;
    }

    /** Waiting, and the moment it goes on has not come yet: a step now is early (its delayed step is queued). */
    public function waitsStill(\DateTimeImmutable $now): bool
    {
        return ReadState::Waiting === $this->state && $now < $this->resumesAt;
    }

    /** Stopped because the source no longer accepts the DJ's login: their next login reads again (QueueLibraryReadHandler). */
    public function waitsForLogin(): bool
    {
        return self::LOGIN_REQUIRED === $this->error;
    }

    /**
     * Queued or running, but not moved for longer than STALLS_AFTER_SECONDS; waiting, but not gone on for that long
     * after the moment it was to resume.
     */
    public function hasStalled(\DateTimeImmutable $now): bool
    {
        $lastExpected = $this->resumesAt ?? $this->updatedAt;

        return !$this->isFinished() && $now->getTimestamp() - $lastExpected->getTimestamp() > self::STALLS_AFTER_SECONDS;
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

    public function resumesAt(): ?\DateTimeImmutable
    {
        return $this->resumesAt;
    }

    public function waitReason(): ?WaitReason
    {
        return $this->waitReason;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function listingOffset(): int
    {
        return $this->listingOffset;
    }

    public function playlistsListed(): int
    {
        return $this->playlistsListed;
    }

    /** Every page of the DJ's playlists is listed: reading goes on from the kept listing. */
    public function listingWhole(): bool
    {
        return null !== $this->playlistsTotal;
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

    private function refuseUnlessRunning(): void
    {
        if (ReadState::Running !== $this->state) {
            $this->refuseWhenFinished();
            throw new ReadFinished(\sprintf('Library read %s is not running.', $this->id->toString()));
        }
    }

    private function refuseWhenFinished(): void
    {
        if ($this->isFinished()) {
            throw new ReadFinished(\sprintf('Library read %s is finished already.', $this->id->toString()));
        }
    }
}
