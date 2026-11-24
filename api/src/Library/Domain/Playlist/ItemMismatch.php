<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\TrackReference;

/** The item at the position is another track than the one to remove. With a fresh snapshot only a client bug gets here: 500. */
final class ItemMismatch extends \DomainException
{
    public function __construct(PlaylistId $playlist, Position $at, TrackReference $found, TrackReference $asked)
    {
        parent::__construct(\sprintf('Playlist %s holds %s at position %d, not %s.', $playlist->toString(), $found->externalId, $at->value, $asked->externalId));
    }
}
