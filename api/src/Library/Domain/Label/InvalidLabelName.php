<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

/** A label name has 1 to 40 characters once trimmed (400 invalid_label_name): the DJ types it, so
 * unlike InvalidValue it is a normal refusal. */
final class InvalidLabelName extends \DomainException
{
    public function __construct()
    {
        parent::__construct('A label name has 1 to 40 characters.');
    }
}
