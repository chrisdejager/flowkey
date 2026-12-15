<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\UserId;

interface SourceAccountRepository
{
    /** A new user, for an account seen for the first time. */
    public function nextUserId(): UserId;

    public function byExternalId(string $source, string $externalId): ?SourceAccount;

    /** Her account at the source, as it is now, without a lock. */
    public function forUser(UserId $user, string $source): ?SourceAccount;

    /** Her account at the source, its row locked until the surrounding transaction ends: one refresh at a time. */
    public function lockedFor(UserId $user, string $source): ?SourceAccount;

    /** A new account also writes its user; the user's name follows the account's. */
    public function save(SourceAccount $account): void;
}
