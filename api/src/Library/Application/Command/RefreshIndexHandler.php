<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

use App\Library\Application\Port\CurrentUser;
use App\Library\Application\Sync\PlaylistIndexSync;

final readonly class RefreshIndexHandler
{
    public function __construct(private CurrentUser $user, private PlaylistIndexSync $sync)
    {
    }

    public function __invoke(RefreshIndex $command): void
    {
        $this->sync->syncAll($this->user->id());
    }
}
