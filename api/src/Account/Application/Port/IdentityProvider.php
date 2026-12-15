<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

use App\Account\Domain\AccessToken;
use App\Account\Domain\Tokens;

/** How a music source logs her in (OAuth with PKCE): one adapter per source, chosen by SourceAdapters. */
interface IdentityProvider
{
    /** The source this provider logs in to, as source_account.source. */
    public function source(): string;

    /** Where her browser goes to log in; the source sends it back to /api/auth/callback with a code and the state. */
    public function authorizeUrl(string $state, string $codeChallenge): string;

    /** @throws LoginRefused */
    public function exchange(string $code, string $codeVerifier): Tokens;

    /** @throws NotAllowedTester */
    public function profile(AccessToken $token): Profile;
}
