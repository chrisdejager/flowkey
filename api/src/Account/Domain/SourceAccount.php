<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\UserId;

/**
 * The account a user logs in with at a music source (one-way door 1): the source's id of her account lives only here,
 * the rest of Flowkey knows her by our own UserId. The name comes from the source's profile at every login.
 */
final class SourceAccount
{
    private function __construct(
        private readonly UserId $user,
        private readonly string $source,
        private readonly string $externalId,
        private string $displayName,
    ) {
    }

    public static function opened(UserId $user, string $source, string $externalId, string $displayName): self
    {
        return new self($user, $source, $externalId, $displayName);
    }

    public function loggedInAgain(string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function user(): UserId
    {
        return $this->user;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function externalId(): string
    {
        return $this->externalId;
    }

    public function displayName(): string
    {
        return $this->displayName;
    }
}
