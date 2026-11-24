<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * The source refused a change (Spotify: 403, 404, 400): nothing changed there. The handler reloads the playlist from
 * the source, so the index equals it again, and lets this through as 409 change_refused (US8).
 */
final class ChangeRefused extends \RuntimeException
{
}
