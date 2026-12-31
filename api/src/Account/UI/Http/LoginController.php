<?php

declare(strict_types=1);

namespace App\Account\UI\Http;

use App\Account\Application\Port\IdentityProvider;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Starts the login: a new state (against forged callbacks) and PKCE verifier go into the DJ's session, and their
 * browser to the source's login page, which sends the DJ back to /api/auth/callback (CallbackAuthenticator).
 */
#[Route('/api/auth/login', name: 'api_auth_login', methods: ['GET'])]
final readonly class LoginController
{
    public const string STATE = 'auth.state';
    public const string VERIFIER = 'auth.verifier';

    public function __construct(private IdentityProvider $identity)
    {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $state = self::random();
        $verifier = self::random();
        $request->getSession()->set(self::STATE, $state);
        $request->getSession()->set(self::VERIFIER, $verifier);

        return new RedirectResponse($this->identity->authorizeUrl($state, self::base64Url(hash('sha256', $verifier, true))));
    }

    /** 32 random bytes, base64url: 43 characters, as RFC 7636 asks of a verifier. */
    private static function random(): string
    {
        return self::base64Url(random_bytes(32));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
