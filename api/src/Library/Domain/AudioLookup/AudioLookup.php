<?php

declare(strict_types=1);

namespace App\Library\Domain\AudioLookup;

/**
 * The key/BPM lookup of this instance (the one row of audio_lookup): key and BPM belong to the recording, not to a
 * user, so there is one lookup for every user's pool. A read queues it when it is idle; the worker then looks up one
 * batch per step (LookUpAudioFeaturesHandler), each step queueing the next, until no recording is missing one, and it
 * is idle again. While it is queued or running, exactly one step is on its way, so a second read queues nothing.
 */
final class AudioLookup
{
    /** Its row in audio_lookup: there is no other. */
    public const int ID = 1;

    private int $id = self::ID;

    private function __construct(private LookupState $state, private \DateTimeImmutable $updatedAt)
    {
    }

    /** As the migration leaves it: nothing to do. */
    public static function idle(\DateTimeImmutable $now): self
    {
        return new self(LookupState::Idle, $now);
    }

    /** @return bool true when it was idle and is queued now: then its first step is to be sent, else one is on its way */
    public function queue(\DateTimeImmutable $now): bool
    {
        if (LookupState::Idle !== $this->state) {
            return false;
        }
        $this->moveTo(LookupState::Queued, $now);

        return true;
    }

    /** A step begins: the first after queue(), or the next one. */
    public function started(\DateTimeImmutable $now): void
    {
        if (LookupState::Idle === $this->state) {
            throw new \LogicException('An idle key/BPM lookup has no step to start.');
        }
        $this->moveTo(LookupState::Running, $now);
    }

    /** Nothing is missing any more, or the lookup stopped: the next read queues it again. */
    public function done(\DateTimeImmutable $now): void
    {
        $this->moveTo(LookupState::Idle, $now);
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

    private function moveTo(LookupState $state, \DateTimeImmutable $now): void
    {
        $this->state = $state;
        $this->updatedAt = $now;
    }
}
