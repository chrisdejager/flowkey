<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Domain\RecordingId;

/** Collects, during one sync, the earliest moment the DJ added each recording anywhere: the candidate for found on. */
final class EarliestAddedAt
{
    /** @var array<string, \DateTimeImmutable> by recording id */
    private array $earliest = [];

    public function add(RecordingId $recording, ?\DateTimeImmutable $addedAt): void
    {
        if (null !== $addedAt) {
            $id = $recording->toString();
            $this->earliest[$id] = min($this->earliest[$id] ?? $addedAt, $addedAt);
        }
    }

    /** @return array<string, \DateTimeImmutable> by recording id */
    public function byRecording(): array
    {
        return $this->earliest;
    }
}
