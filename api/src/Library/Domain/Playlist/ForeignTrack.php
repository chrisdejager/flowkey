<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\Source;

/** A playlist only holds tracks that have a reference in its own source (AGENTS.md, Domain constraints). A client bug: 500. */
final class ForeignTrack extends \DomainException
{
    public function __construct(Source $playlist, Source $track)
    {
        parent::__construct(\sprintf('A %s playlist only holds %s tracks, got one from %s.', $playlist->value, $playlist->value, $track->value));
    }
}
