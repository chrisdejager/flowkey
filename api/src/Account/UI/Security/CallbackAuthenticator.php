<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Account\Application\LogIn;
use App\Account\Application\Port\LoginRefused;
use App\Account\Application\Port\NotAllowedTester;
use App\Account\UI\Http\LoginController;
use App\Library\Application\Command\QueueLibraryRead;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * GET /api/auth/callback?code&state: where the source sends the DJ back after the login it started (LoginController).
 * The state must be the one in the DJ's session (one use), then LogIn makes or finds their user; the DJ stays logged in
 * with a remember-me cookie until the DJ logs out, and their first login queues the read of their library.
 */
final class CallbackAuthenticator extends AbstractAuthenticator
{
    public const string ROUTE = 'api_auth_callback';

    public function __construct(private readonly LogIn $logIn, private readonly CommandBus $bus, private readonly LoggerInterface $logger)
    {
    }

    public function supports(Request $request): bool
    {
        return self::ROUTE === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        $session = $request->getSession();
        $state = $session->remove(LoginController::STATE);
        $verifier = $session->remove(LoginController::VERIFIER);
        $code = $request->query->get('code');
        if (!\is_string($state) || !\is_string($verifier) || !\is_string($code) || !hash_equals($state, (string) $request->query->get('state'))) {
            throw new LoginNotAccepted(LoginNotAccepted::FAILED);
        }

        try {
            $user = ($this->logIn)($code, $verifier);
        } catch (NotAllowedTester $refused) {
            throw new LoginNotAccepted(LoginNotAccepted::NOT_ALLOWED, $refused);
        } catch (LoginRefused $refused) {
            throw new LoginNotAccepted(LoginNotAccepted::FAILED, $refused);
        }

        return new SelfValidatingPassport(new UserBadge($user->toString()), [new RememberMeBadge()->enable()]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $this->bus->dispatch(new QueueLibraryRead($token->getUserIdentifier(), ReadTrigger::FirstLogin->value));

        return new RedirectResponse('/');
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $reason = $exception instanceof LoginNotAccepted ? $exception->reason : LoginNotAccepted::FAILED;
        $this->logger->info('login refused', ['reason' => $reason, 'exception' => ($exception->getPrevious() ?? $exception)::class]);

        return new RedirectResponse('/login?error='.$reason);
    }
}
