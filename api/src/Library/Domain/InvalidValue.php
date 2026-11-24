<?php

declare(strict_types=1);

namespace App\Library\Domain;

/**
 * A value object was asked to hold an illegal value. Outside input is parsed at the boundary, so inside the app this
 * means a bug or corrupt source data, never a normal refusal.
 */
final class InvalidValue extends \DomainException
{
}
