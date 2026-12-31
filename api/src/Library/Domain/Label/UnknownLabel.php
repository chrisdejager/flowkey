<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

use App\Library\Domain\LabelId;

/** No label with this id among the DJ's (404 unknown_label). */
final class UnknownLabel extends \DomainException
{
    public function __construct(LabelId $id)
    {
        parent::__construct(\sprintf('No label %s.', $id->toString()));
    }
}
