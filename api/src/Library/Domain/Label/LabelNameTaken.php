<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

/** The DJ already has a label by this name (409 label_name_taken). */
final class LabelNameTaken extends \DomainException
{
    public function __construct(LabelName $name)
    {
        parent::__construct(\sprintf('There is already a label "%s".', $name->value));
    }
}
