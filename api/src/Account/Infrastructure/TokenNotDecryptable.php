<?php

declare(strict_types=1);

namespace App\Account\Infrastructure;

/** A stored token that does not open: an unknown key id, or a value changed since it was sealed. */
final class TokenNotDecryptable extends \RuntimeException
{
}
