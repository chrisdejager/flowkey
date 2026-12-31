<?php

declare(strict_types=1);

namespace App\Tests\Api\Shared;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\RouterInterface;

/** Without a session every /api route answers 401 not_logged_in, except the three of the login itself and the source offer (AboutTest). */
final class LoginRequiredTest extends ApiTestCase
{
    private const array OPEN = ['/api/auth/login', '/api/auth/callback', '/api/auth/logout', '/api/about'];

    #[Test]
    public function every_api_route_but_the_login_needs_the_djs_session(): void
    {
        $this->logOut();
        $this->client->disableReboot();
        $checked = [];

        foreach ($this->service(RouterInterface::class)->getRouteCollection() as $route) {
            $path = $route->getPath();
            if (!str_starts_with($path, '/api/') || \in_array($path, self::OPEN, true)) {
                continue;
            }
            $uri = strtr($path, ['{id}' => '019ab0c0-0000-7000-8000-0000000000aa', '{position}' => '0']);
            foreach ($route->getMethods() as $method) {
                $this->client->request($method, $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

                self::assertResponseStatusCodeSame(401, $method.' '.$path);
                self::assertSame('not_logged_in', $this->json()['error'], $method.' '.$path);
                $checked[] = $method.' '.$path;
            }
        }

        self::assertContains('GET /api/me', $checked);
        self::assertContains('POST /api/commands/insert-track', $checked);
        self::assertGreaterThan(15, \count($checked));
    }

    #[Test]
    public function the_login_routes_are_open(): void
    {
        $this->logOut();

        $this->client->request('GET', '/api/auth/login');

        self::assertResponseRedirects();
    }
}
