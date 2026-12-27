<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

/** The device she chose is not among her devices (any more): it went away. The fake player also refuses so one that takes no commands. */
final class UnknownDevice extends \RuntimeException
{
}
