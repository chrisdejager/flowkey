<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

use App\Library\Domain\LabelId;

/** A label a recording has, as the matching sees it: which one (for the filter) and its name (for the chip). */
final readonly class LabelTag
{
    public function __construct(public LabelId $id, public string $name)
    {
    }
}
