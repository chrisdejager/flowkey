<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * The source lists the playlist but keeps its items closed (Spotify may answer 403 for a playlist the DJ follows, spike
 * 1): not an error, the playlist is indexed with its items not known.
 */
final class ItemsNotReadable extends \RuntimeException
{
}
