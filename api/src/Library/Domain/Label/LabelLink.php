<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

use App\Library\Domain\PlaylistId;

/** A playlist that feeds a label. An entity of the Label aggregate, with its own id like a playlist's items. */
final class LabelLink
{
    /** Handed out by the database on the first save (an identity column); null before it. */
    public private(set) ?int $id = null;

    public function __construct(public private(set) Label $label, private readonly PlaylistId $playlist)
    {
    }

    public function playlist(): PlaylistId
    {
        return $this->playlist;
    }
}
