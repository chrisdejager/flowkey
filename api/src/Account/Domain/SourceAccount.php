<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\UserId;

/**
 * The account a user logs in with at a music source (one-way door 1): the source's id of her account lives only here,
 * the rest of Flowkey knows her by our own UserId. The name comes from the source's profile at every login, the
 * tokens from every login and every refresh; they are plain here and sealed at rest by the repository.
 */
final class SourceAccount
{
    /** An access token this close to its expiry is refreshed first: a call made with it could outlive it. */
    private const string MARGIN = '+1 minute';

    private function __construct(
        private readonly UserId $user,
        private readonly string $source,
        private readonly string $externalId,
        private string $displayName,
        private Tokens $tokens,
    ) {
    }

    public static function opened(UserId $user, string $source, string $externalId, string $displayName, Tokens $tokens): self
    {
        return new self($user, $source, $externalId, $displayName, $tokens);
    }

    public function loggedInAgain(string $displayName, Tokens $tokens): void
    {
        $this->displayName = $displayName;
        $this->tokens = $tokens;
    }

    public function refreshed(Tokens $tokens): void
    {
        $this->tokens = $tokens;
    }

    /** Null when it has expired, or expires within a minute: then it needs a refresh. */
    public function accessToken(\DateTimeImmutable $now): ?AccessToken
    {
        return $now->modify(self::MARGIN) < $this->tokens->expiresAt ? $this->tokens->access : null;
    }

    public function refreshToken(): RefreshToken
    {
        return $this->tokens->refresh;
    }

    public function tokens(): Tokens
    {
        return $this->tokens;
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
