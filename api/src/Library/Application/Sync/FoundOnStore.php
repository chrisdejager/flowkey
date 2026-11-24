<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Domain\UserId;

interface FoundOnStore
{
    /**
     * Found on becomes the earlier of what is stored and what is given: it never moves later (architecture, one-way
     * door 3).
     *
     * @param array<string, \DateTimeImmutable> $earliest by recording id
     */
    public function recordEarliest(UserId $user, array $earliest): void;
}
