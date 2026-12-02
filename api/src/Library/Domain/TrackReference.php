<?php

declare(strict_types=1);

namespace App\Library\Domain;

/**
 * A recording as one source knows it: the source and the source's own id (a Spotify track id). One recording can
 * have several (architecture, one-way door 1).
 */
final readonly class TrackReference
{
    public function __construct(public Source $source, public string $externalId)
    {
        if ('' === $externalId) {
            throw new InvalidValue('A track reference needs the id the source uses.');
        }
    }

    /** One string per reference, to look it up in a map. */
    public function key(): string
    {
        return $this->source->value.':'.$this->externalId;
    }

    public function equals(self $other): bool
    {
        return $this->source === $other->source && $this->externalId === $other->externalId;
    }
}
