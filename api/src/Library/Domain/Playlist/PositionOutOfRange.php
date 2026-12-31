<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;

/** A new track can go before any item or after the last one, a moved one to the place of any item. With a fresh snapshot only a client bug gets here. */
final class PositionOutOfRange extends \DomainException
{
    public function __construct(PlaylistId $playlist, int $count, int $last, Position $at)
    {
        parent::__construct(\sprintf('Playlist %s has %d items: a track goes at position 0 to %d, not %d.', $playlist->toString(), $count, $last, $at->value));
    }
}
