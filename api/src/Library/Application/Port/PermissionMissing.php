<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * The source does not let Flowkey do this with the DJ's present login (Spotify: 403): that login is from before Flowkey
 * asked for the permission. Logging in once more gives it.
 */
final class PermissionMissing extends \RuntimeException
{
}
