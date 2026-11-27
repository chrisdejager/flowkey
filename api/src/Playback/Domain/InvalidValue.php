<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/** A value object of Playback was made with a value it cannot hold. */
final class InvalidValue extends \InvalidArgumentException
{
}
