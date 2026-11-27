<?php

declare(strict_types=1);

namespace App\Shared\UI;

/** A query string is not what the endpoint takes (400 invalid_query): a client bug, nothing was read. */
final class InvalidQuery extends \InvalidArgumentException
{
}
