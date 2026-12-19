<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * A shared value object was asked to hold an illegal value. Outside input is parsed at the boundary, so inside the
 * app this means a bug or corrupt data, never a normal refusal.
 */
final class InvalidValue extends \DomainException
{
}
