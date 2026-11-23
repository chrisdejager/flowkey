<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** A playlist as its source knows it: the source and the source's own id for it. */
final readonly class PlaylistReference
{
    public function __construct(public Source $source, public string $externalId)
    {
        if ('' === $externalId) {
            throw new InvalidValue('A playlist reference needs the id the source uses.');
        }
    }
}
