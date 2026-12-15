<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

use App\Shared\Domain\UserId;

/**
 * One read of her whole library from the source (a row of sync_run): queued by her first login or by "Refresh", read
 * by the worker, then done or failed. At most one per user is queued or running (the index sync_run_active).
 */
final class LibraryRead
{
    private ReadState $state = ReadState::Queued;
    private ?\DateTimeImmutable $startedAt = null;
    private ?\DateTimeImmutable $finishedAt = null;
    /** A code (login_required, source_error), never content from the source. */
    private ?string $error = null;

    private function __construct(
        private readonly LibraryReadId $id,
        private readonly UserId $userId,
        private readonly ReadTrigger $trigger,
        private readonly \DateTimeImmutable $queuedAt,
    ) {
    }

    public static function queued(LibraryReadId $id, UserId $user, ReadTrigger $trigger, \DateTimeImmutable $now): self
    {
        return new self($id, $user, $trigger, $now);
    }

    /** The worker begins (or, after a redelivery, takes up again) the read. */
    public function started(\DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        if (ReadState::Queued === $this->state) {
            $this->state = ReadState::Running;
            $this->startedAt = $now;
        }
    }

    public function done(\DateTimeImmutable $now): void
    {
        if (ReadState::Running !== $this->state) {
            $this->refuseWhenFinished();
            throw new ReadFinished(\sprintf('Library read %s has not started.', $this->id->toString()));
        }
        $this->state = ReadState::Done;
        $this->finishedAt = $now;
    }

    public function failed(string $code, \DateTimeImmutable $now): void
    {
        $this->refuseWhenFinished();
        $this->state = ReadState::Failed;
        $this->error = $code;
        $this->finishedAt = $now;
    }

    public function isFinished(): bool
    {
        return null !== $this->finishedAt;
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

    private function refuseWhenFinished(): void
    {
        if ($this->isFinished()) {
            throw new ReadFinished(\sprintf('Library read %s is finished already.', $this->id->toString()));
        }
    }
}
