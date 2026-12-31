<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\Tokens;
use App\Shared\Application\SourceBusy;

/** How a music source logs the DJ in (OAuth with PKCE): one adapter per source, chosen by SourceAdapters. */
interface IdentityProvider
{
    /** The source this provider logs in to, as source_account.source. */
    public function source(): string;

    /** Where the DJ's browser goes to log in; the source sends it back to /api/auth/callback with a code and the state. */
    public function authorizeUrl(string $state, string $codeChallenge): string;

    /** @throws LoginRefused */
    public function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $codeVerifier): Tokens;

    /**
     * A new access token for the refresh token; the refresh token stays the same unless the source sends a new one.
     *
     * @throws LoginRefused when the source no longer accepts the refresh token: the DJ has to log in again
     * @throws SourceBusy   when the source cannot answer now: the DJ stays logged in
     */
    public function refresh(RefreshToken $token): Tokens;

    /** @throws NotAllowedTester */
    public function profile(AccessToken $token): Profile;
}
