<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** A music source with its own playlists and track ids. Phase 1 only has the fake one. */
enum Source: string
{
    case Fake = 'fake';
    case Spotify = 'spotify';
}
