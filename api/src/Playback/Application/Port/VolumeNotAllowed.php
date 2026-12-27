<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

/** The device it plays on sets its own volume (many phones): it takes none from Flowkey. */
final class VolumeNotAllowed extends \RuntimeException
{
}
