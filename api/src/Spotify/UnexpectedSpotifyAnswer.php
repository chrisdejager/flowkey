<?php

declare(strict_types=1);

namespace App\Spotify;

/** Spotify answered with a shape the adapter does not know: a missing field or one of another type. */
final class UnexpectedSpotifyAnswer extends \RuntimeException
{
}
