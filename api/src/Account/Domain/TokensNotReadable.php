<?php

declare(strict_types=1);

namespace App\Account\Domain;

/**
 * Her stored tokens cannot be opened any more: the key they were sealed with is gone (rotated out, or lost). Not
 * an error of hers: she logs in again, which replaces them.
 */
final class TokensNotReadable extends \RuntimeException
{
}
