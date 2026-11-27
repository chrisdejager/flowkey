<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

/** The source has no active device to play on; the UI says so and links to the track. */
final class NoActiveDevice extends \RuntimeException
{
}
