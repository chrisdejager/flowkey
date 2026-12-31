<?php

declare(strict_types=1);

namespace App\Account\Infrastructure\Fake;

use App\Account\Application\Port\IdentityProvider;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\Application\Port\Profile;
use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Account\Domain\Tokens;

/**
 * Logs in without leaving Flowkey, for local stacks, previews and tests: the authorize URL leads straight back to the
 * callback with the code of "Test DJ". Tests log in other users with a code `fake:<id>`; the id NOT_A_TESTER is
 * refused as Spotify refuses an account that is not on the app's tester list.
 */
final readonly class FakeIdentityProvider implements IdentityProvider
{
    public const string SOURCE = 'fake';
    public const string TEST_DJ = 'fake-dj';
    public const string NOT_A_TESTER = 'not-a-tester';
    private const string CODE = 'fake:';
    private const string TOKEN = 'fake-access:';
    private const string REFRESH = 'fake-refresh:';

    public function source(): string
    {
        return self::SOURCE;
    }

    public function authorizeUrl(string $state, string $codeChallenge): string
    {
        return '/api/auth/callback?'.http_build_query(['code' => self::codeOf(self::TEST_DJ), 'state' => $state]);
    }

    /** The code the source hands the callback for the account $id: what LogIn exchanges for the DJ's tokens. */
    public static function codeOf(string $id): string
    {
        return self::CODE.$id;
    }

    public function exchange(string $code, string $codeVerifier): Tokens
    {
        if (!str_starts_with($code, self::CODE) || self::CODE === $code) {
            throw new LoginRefused(\sprintf('The fake identity provider knows no code "%s".', $code));
        }

        return self::tokens(substr($code, \strlen(self::CODE)));
    }

    public function refresh(RefreshToken $token): Tokens
    {
        if (!str_starts_with($token->value, self::REFRESH) || self::REFRESH === $token->value) {
            throw new LoginRefused('The fake identity provider knows no such refresh token.');
        }

        return self::tokens(substr($token->value, \strlen(self::REFRESH)));
    }

    public function profile(AccessToken $token): Profile
    {
        $id = substr($token->value, \strlen(self::TOKEN));
        if (self::NOT_A_TESTER === $id) {
            throw new NotAllowedTester(\sprintf('The fake identity provider refuses "%s" as a tester.', $id));
        }

        return new Profile($id, self::TEST_DJ === $id ? 'Test DJ' : $id);
    }

    private static function tokens(string $id): Tokens
    {
        return new Tokens(new AccessToken(self::TOKEN.$id), new RefreshToken(self::REFRESH.$id), new \DateTimeImmutable('+1 hour'));
    }
}
