<?php

declare(strict_types=1);

namespace App\Account\Domain;

/**
 * The DJ's stored tokens cannot be opened any more: the key they were sealed with is gone (rotated out, or lost). Not
 * an error of the DJ's: the DJ logs in again, which replaces them.
 */
final class TokensNotReadable extends \RuntimeException
{
}
