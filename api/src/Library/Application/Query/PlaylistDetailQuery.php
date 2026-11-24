<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\UserId;

interface PlaylistDetailQuery
{
    /** @throws UnknownPlaylist */
    public function get(UserId $user, PlaylistId $id): PlaylistDetail;
}
