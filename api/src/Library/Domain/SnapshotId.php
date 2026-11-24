<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** The source's version of a playlist: it changes with every change to the playlist. */
final readonly class SnapshotId
{
    public function __construct(public string $value)
    {
        if ('' === $value) {
            throw new InvalidValue('A snapshot id cannot be empty.');
        }
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
