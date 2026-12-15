<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

/** A library read was asked to move in a way its state does not allow: a bug, never a normal refusal. */
final class ReadFinished extends \DomainException
{
}
