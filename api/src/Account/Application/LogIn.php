<?php

declare(strict_types=1);

namespace App\Account\Application;

use App\Account\Application\Port\IdentityProvider;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Domain\SourceAccount;
use App\Account\Domain\SourceAccountRepository;
use App\Shared\Domain\UserId;

/**
 * Logs her in with the code the source sent back: the account she logged in with is found or opened, with a new user
 * for an account seen for the first time. A service, not a command on the bus: the login needs the user id back.
 */
final readonly class LogIn
{
    public function __construct(private IdentityProvider $identity, private SourceAccountRepository $accounts)
    {
    }

    /**
     * @throws LoginRefused
     * @throws NotAllowedTester
     */
    public function __invoke(string $code, string $codeVerifier): UserId
    {
        $tokens = $this->identity->exchange($code, $codeVerifier);
        $profile = $this->identity->profile($tokens->access);
        $account = $this->accounts->byExternalId($this->identity->source(), $profile->externalId);
        if (null === $account) {
            $account = SourceAccount::opened($this->accounts->nextUserId(), $this->identity->source(), $profile->externalId, $profile->displayName, $tokens);
        } else {
            $account->loggedInAgain($profile->displayName, $tokens);
        }
        $this->accounts->save($account);

        return $account->user();
    }
}
