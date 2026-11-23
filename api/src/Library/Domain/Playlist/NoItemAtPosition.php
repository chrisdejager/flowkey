<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;

/** The playlist has no item at this position (404 no_item_at_position), e.g. after it got shorter in the source. */
final class NoItemAtPosition extends \DomainException
{
    public function __construct(PlaylistId $playlist, Position $position)
    {
        parent::__construct(\sprintf('Playlist %s has no item at position %d.', $playlist->toString(), $position->value));
    }
}
