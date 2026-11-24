<?php

declare(strict_types=1);

namespace App\Library\Infrastructure;

use App\Library\Application\Port\CurrentUser;
use App\Library\Domain\UserId;

/**
 * Phase 1 has no login (architecture, decision 8): one user, inserted by the first migration, is always the current
 * one. Phase 2 replaces this with the Spotify login.
 */
final readonly class SeededCurrentUser implements CurrentUser
{
    public const string ID = '019ab0c0-0000-7000-8000-000000000001';

    public function id(): UserId
    {
        return UserId::fromString(self::ID);
    }
}
