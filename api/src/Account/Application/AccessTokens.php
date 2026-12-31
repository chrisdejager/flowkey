<?php

declare(strict_types=1);

namespace App\Account\Application;

use App\Account\Application\Port\IdentityProvider;
use App\Account\Application\Port\LoginRefused;
use App\Account\Domain\AccessToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Account\Domain\TokensNotReadable;
use App\Shared\Application\ActingUser;
use App\Shared\Application\LoginNoLongerAccepted;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\Transaction;
use App\Shared\Domain\UserId;
use Psr\Clock\ClockInterface;

/**
 * A valid access token for the acting user at the source this environment logs in with, for the source's adapter.
 * An expired one is refreshed under the account's row lock, so a web request and the worker never refresh at once:
 * the source may hand out a new refresh token, and a second refresh with the old one would be refused.
 */
final readonly class AccessTokens
{
    public function __construct(
        private ActingUser $acting,
        private SourceAccountRepository $accounts,
        private IdentityProvider $identity,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Outside a transaction only: a refresh commits on its own, so a rollback of other work never takes a new refresh
     * token with it (the source may have retired the old one), and the row lock is held for the refresh alone.
     *
     * @throws NotLoggedIn when nobody is acting, the DJ has no account at the source or their stored tokens cannot be opened;
     *                     LoginNoLongerAccepted when the source refuses the refresh
     */
    public function current(): AccessToken
    {
        return $this->withAccount(fn (UserId $user, string $source): AccessToken => $this->valid($this->accounts->forUser($user, $source))
            ?? $this->transaction->run(fn (): AccessToken => $this->refreshed($this->accounts->lockedFor($user, $source))));
    }

    /**
     * A new access token after the source refused $refused before it expired (Spotify can reject a token early): the
     * same refresh as current()'s, under the lock, unless another process has replaced the refused token meanwhile.
     *
     * @throws NotLoggedIn as current()
     */
    public function refreshedAfter(AccessToken $refused): AccessToken
    {
        return $this->withAccount(fn (UserId $user, string $source): AccessToken => $this->transaction->run(
            fn (): AccessToken => $this->refreshed($this->accounts->lockedFor($user, $source), $refused),
        ));
    }

    /**
     * The DJ's id at the source (Spotify's user id), as their login stored it, without asking the source: the source's
     * adapter tells the DJ's own playlists by it.
     *
     * @throws NotLoggedIn as current()
     */
    public function accountId(): string
    {
        return $this->withAccount(fn (UserId $user, string $source): string => $this->accounts->forUser($user, $source)?->externalId()
            ?? throw new NotLoggedIn('The DJ has no account at the source this environment logs in with.'));
    }

    /**
     * @template T
     *
     * @param \Closure(UserId, string): T $token
     *
     * @return T
     */
    private function withAccount(\Closure $token): mixed
    {
        if ($this->transaction->isOpen()) {
            throw new \LogicException('Ask for their access token outside a transaction: read the source before writing.');
        }
        try {
            return $token($this->acting->id(), $this->identity->source());
        } catch (TokensNotReadable $lost) {
            throw new NotLoggedIn('Their stored tokens cannot be opened: the DJ has to log in again.', $lost);
        }
    }

    private function refreshed(?SourceAccount $account, ?AccessToken $refused = null): AccessToken
    {
        // Another process may have refreshed it while this one waited for the lock.
        $valid = $this->valid($account);
        if (null !== $valid && $valid->value !== $refused?->value) {
            return $valid;
        }
        if (null === $account) {
            throw new NotLoggedIn('The DJ has no account at the source this environment logs in with.');
        }
        try {
            $tokens = $this->identity->refresh($account->refreshToken());
        } catch (LoginRefused $refusal) {
            throw new LoginNoLongerAccepted('The source refused the refresh of their access token: the DJ has to log in again.', $refusal);
        }
        $account->refreshed($tokens);
        $this->accounts->save($account);

        return $tokens->access;
    }

    private function valid(?SourceAccount $account): ?AccessToken
    {
        return $account?->accessToken($this->clock->now());
    }
}
