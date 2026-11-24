<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** A playlist that feeds a label. */
final readonly class LabelPlaylistView
{
    public function __construct(public string $id, public string $name)
    {
    }
}
