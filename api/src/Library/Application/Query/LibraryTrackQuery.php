<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Shared\Domain\UserId;

interface LibraryTrackQuery
{
    /**
     * The recording a source knows under this id, as she sees it, but only when the reference is in her library: among
     * her Liked songs or the items of her playlists. Null otherwise, also when the index knows it from someone else.
     */
    public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack;
}
