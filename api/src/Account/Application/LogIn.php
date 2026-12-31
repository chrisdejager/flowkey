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
 * Logs the DJ in with the code the source sent back: the account the DJ logged in with is found or opened, with a new
 * user for an account seen for the first time. A service, not a command on the bus: the login needs the user id back.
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
    public function __invoke(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $codeVerifier): UserId
    {
        $tokens = $this->identity->exchange($code, $codeVerifier);
        $profile = $this->identity->profile($tokens->access);
        $source = $this->identity->source();
        // A known account keeps its user; name and tokens are those of now, so the old tokens are never read.
        $user = $this->accounts->userOf($source, $profile->externalId) ?? $this->accounts->nextUserId();
        $this->accounts->save(SourceAccount::opened($user, $source, $profile->externalId, $profile->displayName, $tokens));

        return $user;
    }
}
