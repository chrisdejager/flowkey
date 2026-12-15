<?php

declare(strict_types=1);

namespace App\Shared\UI;

/** A POST to the API whose body is not declared JSON (415 unsupported_media_type): nothing was done. */
final class UnsupportedMediaType extends \InvalidArgumentException
{
}
