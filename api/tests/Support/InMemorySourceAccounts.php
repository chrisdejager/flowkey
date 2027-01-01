<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Shared\Domain\UserId;

/** Source accounts in memory for unit tests; counts the locks taken, which a database would hold. */
class InMemorySourceAccounts implements SourceAccountRepository
{
    /** @var array<string, SourceAccount> by source and external id */
    public array $saved = [];
    public int $locks = 0;

    public function __construct(private readonly string $newUser = '019ab0c0-1111-7000-8000-000000000001')
    {
    }

    public function nextUserId(): UserId
    {
        return UserId::fromString($this->newUser);
    }

    public function userOf(string $source, string $externalId): ?UserId
    {
        return ($this->saved[$source.'/'.$externalId] ?? null)?->user();
    }

    public function usersOf(string $source): array
    {
        $accounts = array_filter($this->saved, static fn (SourceAccount $account): bool => $account->source() === $source);

        return array_values(array_map(static fn (SourceAccount $account): UserId => $account->user(), $accounts));
    }

    public function forUser(UserId $user, string $source): ?SourceAccount
    {
        foreach ($this->saved as $account) {
            if ($account->user()->toString() === $user->toString() && $account->source() === $source) {
                return clone $account;
            }
        }

        return null;
    }

    public function lockedFor(UserId $user, string $source): ?SourceAccount
    {
        ++$this->locks;

        return $this->forUser($user, $source);
    }

    public function save(SourceAccount $account): void
    {
        $this->saved[$account->source().'/'.$account->externalId()] = clone $account;
    }
}
