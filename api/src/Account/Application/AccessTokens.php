<?php

declare(strict_types=1);

namespace App\Account\Application;

use App\Account\Application\Port\IdentityProvider;
use App\Account\Application\Port\LoginRefused;
use App\Account\Domain\AccessToken;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Shared\Application\ActingUser;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\Transaction;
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

    /** @throws NotLoggedIn when nobody is acting, she has no account at the source, or the source refuses the refresh */
    public function current(): AccessToken
    {
        $user = $this->acting->id();
        $source = $this->identity->source();

        return $this->valid($this->accounts->forUser($user, $source))
            ?? $this->transaction->run(fn (): AccessToken => $this->refreshed($this->accounts->lockedFor($user, $source)));
    }

    private function refreshed(?SourceAccount $account): AccessToken
    {
        // Another process may have refreshed it while this one waited for the lock.
        $valid = $this->valid($account);
        if (null !== $valid || null === $account) {
            return $valid ?? throw new NotLoggedIn('She has no account at the source this environment logs in with.');
        }
        try {
            $tokens = $this->identity->refresh($account->refreshToken());
        } catch (LoginRefused $refused) {
            throw new NotLoggedIn('The source refused the refresh of her access token: she has to log in again.', $refused);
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
