<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Shared\Infrastructure\RequestId\RequestIdSubscriber;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** Without a session every /api route but the login ones answers 401 not_logged_in; the web shows the login screen. */
final readonly class JsonEntryPoint implements AuthenticationEntryPointInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(
            ['error' => 'not_logged_in', 'requestId' => $request->attributes->get(RequestIdSubscriber::ATTRIBUTE)],
            Response::HTTP_UNAUTHORIZED,
        );
    }
}
