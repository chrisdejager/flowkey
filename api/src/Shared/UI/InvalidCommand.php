<?php

declare(strict_types=1);

namespace App\Shared\UI;

/** A command's body is not what the endpoint takes (400 invalid_command): a client bug, nothing was done. */
final class InvalidCommand extends \InvalidArgumentException
{
}
