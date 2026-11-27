<?php

declare(strict_types=1);

namespace App\Playback\Application\Port;

/** There is no active Spotify device to play on (Spotify: 404 NO_ACTIVE_DEVICE); the UI says so and links to the track. */
final class NoActiveDevice extends \RuntimeException
{
}
