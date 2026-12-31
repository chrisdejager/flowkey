<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Shared\Domain\UserId;

interface LibraryTrackQuery
{
    /**
     * The recording a source knows under this id, as the DJ sees it, but only when the reference is in their library:
     * among the DJ's Liked songs or the items of their playlists. Null otherwise, also when the index knows it from
     * someone else.
     */
    public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack;
}
