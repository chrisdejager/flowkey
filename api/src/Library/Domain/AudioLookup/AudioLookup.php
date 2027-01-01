<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

/**
 * The key/BPM lookup of this instance (the one row of audio_lookup): key and BPM belong to the recording, not to a
 * user, so there is one lookup for every user's pool. A read queues it when it is idle; the worker then looks up one
 * batch per step (LookUpAudioFeaturesHandler), each step queueing the next, until no recording is missing one, and it
 * is idle again. When a key/BPM source is busy or down the lookup waits until a moment, with its next step sent for
 * then. While it is queued, running or waiting, exactly one step is on its way, so a second read queues nothing, except
 * when it has stalled: not moved for STALLS_AFTER_SECONDS, or that long after the moment it was to go on. Its step is
 * taken to be lost then, and the next read queues it anew. A step that comes after all (the worker was busy with a long
 * read) makes a second chain of steps, which only shares the work and ends with the first.
 */
final class AudioLookup
{
    /** Its row in audio_lookup: there is no other. */
    public const int ID = 1;

    /** Longer than a step, and than the 5 minutes after which the queue hands a step of a worker that died out again; as a library read's. */
    public const int STALLS_AFTER_SECONDS = 600;

    private int $id = self::ID;
    /** Set exactly while it waits, in whole seconds, as the database keeps it. */
    private ?\DateTimeImmutable $resumesAt = null;
    /** Set exactly while it waits, as resumesAt. */
    private ?LookupWaitReason $waitReason = null;

    private function __construct(private LookupState $state, private \DateTimeImmutable $updatedAt)
    {
    }

    /** As the migration leaves it: nothing to do. */
    public static function idle(\DateTimeImmutable $now): self
    {
        return new self(LookupState::Idle, $now);
    }

    /** @return bool true when it was idle or had stalled and is queued now: then its first step is to be sent, else one is on its way */
    public function queue(\DateTimeImmutable $now): bool
    {
        if (LookupState::Idle !== $this->state && !$this->hasStalled($now)) {
            return false;
        }
        $this->moveTo(LookupState::Queued, $now);

        return true;
    }

    /** A step begins: the first after queue(), the next one, or after a wait the one sent for its end (waitsStill()). */
    public function started(\DateTimeImmutable $now): void
    {
        if (LookupState::Idle === $this->state) {
            throw new \LogicException('An idle key/BPM lookup has no step to start.');
        }
        if ($this->waitsStill($now)) {
            throw new \LogicException(\sprintf('The key/BPM lookup waits until %s.', $this->resumesAt->format(\DATE_ATOM)));
        }
        $this->moveTo(LookupState::Running, $now);
    }

    /**
     * A key/BPM source is busy or down: the lookup goes on at $resumesAt (rounded up to a whole second, so never before
     * the moment the source named), and its next step is sent for then. A lookup that waits already can be made to wait
     * again: a second chain of steps (a redelivery) met the same source.
     *
     * @phpstan-assert !null $this->resumesAt()
     */
    public function waitUntil(\DateTimeImmutable $resumesAt, LookupWaitReason $reason, \DateTimeImmutable $now): void
    {
        if (LookupState::Idle === $this->state) {
            throw new \LogicException('An idle key/BPM lookup has nothing to wait for.');
        }
        $this->moveTo(LookupState::Waiting, $now);
        $this->resumesAt = self::wholeSecond($resumesAt);
        $this->waitReason = $reason;
    }

    /**
     * Waiting, and the moment it goes on has not come yet: a step now is early, the one sent for then is on its way.
     *
     * @phpstan-assert-if-true !null $this->resumesAt
     * @phpstan-assert-if-true !null $this->resumesAt()
     */
    public function waitsStill(\DateTimeImmutable $now): bool
    {
        return null !== $this->resumesAt && $now < $this->resumesAt;
    }

    /** Nothing is missing any more, or the lookup stopped: the next read queues it again. */
    public function done(\DateTimeImmutable $now): void
    {
        $this->moveTo(LookupState::Idle, $now);
    }

    private function hasStalled(\DateTimeImmutable $now): bool
    {
        $lastExpected = $this->resumesAt ?? $this->updatedAt;

        return $now->getTimestamp() - $lastExpected->getTimestamp() > self::STALLS_AFTER_SECONDS;
    }

    public function id(): int
    {
        return $this->id;
    }

    public function state(): LookupState
    {
        return $this->state;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function resumesAt(): ?\DateTimeImmutable
    {
        return $this->resumesAt;
    }

    public function waitReason(): ?LookupWaitReason
    {
        return $this->waitReason;
    }

    private function moveTo(LookupState $state, \DateTimeImmutable $now): void
    {
        $this->state = $state;
        $this->resumesAt = null;
        $this->waitReason = null;
        $this->updatedAt = $now;
    }

    private static function wholeSecond(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        $seconds = $moment->getTimestamp() + ('000000' === $moment->format('u') ? 0 : 1);

        return new \DateTimeImmutable('@'.$seconds)->setTimezone($moment->getTimezone());
    }
}
