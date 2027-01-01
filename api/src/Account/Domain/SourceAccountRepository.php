<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\UserId;

interface SourceAccountRepository
{
    /** A new user, for an account seen for the first time. */
    public function nextUserId(): UserId;

    /** Whose account this is, without its tokens: a login replaces them, so it never needs the old ones. */
    public function userOf(string $source, string $externalId): ?UserId;

    /** @return list<UserId> everyone with an account at the source, without its tokens */
    public function usersOf(string $source): array;

    /**
     * The DJ's account at the source, as it is now, without a lock.
     *
     * @throws TokensNotReadable
     */
    public function forUser(UserId $user, string $source): ?SourceAccount;

    /**
     * The DJ's account at the source, its row locked until the surrounding transaction ends: one refresh at a time.
     *
     * @throws TokensNotReadable
     */
    public function lockedFor(UserId $user, string $source): ?SourceAccount;

    /** A new account also writes its user; the user's name follows the account's. */
    public function save(SourceAccount $account): void;
}
