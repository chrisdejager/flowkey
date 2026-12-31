<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

/** The device the DJ chose is not among their devices (any more): it went away. The fake player also refuses so one that takes no commands. */
final class UnknownDevice extends \RuntimeException
{
}
