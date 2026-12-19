<?php

declare(strict_types=1);

namespace App\Tests\Api\Account;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/** FLOWKEY_COOKIE_SECURE: on main the session and remember-me cookies only travel over HTTPS. */
final class SecureCookiesTest extends ApiTestCase
{
    #[Test]
    public function the_cookies_are_secure_when_asked(): void
    {
        self::assertSame(['MOCKSESSID' => true, 'REMEMBERME' => true], $this->loginCookiesSecure('true'));
    }

    #[Test]
    public function the_cookies_are_not_secure_by_default(): void
    {
        self::assertSame(['MOCKSESSID' => false, 'REMEMBERME' => false], $this->loginCookiesSecure('false'));
    }

    /** @return array<string, bool> whether each cookie the login sets is Secure */
    private function loginCookiesSecure(string $setting): array
    {
        $before = $_ENV['FLOWKEY_COOKIE_SECURE'] ?? null;
        $_ENV['FLOWKEY_COOKIE_SECURE'] = $setting;
        try {
            self::ensureKernelShutdown();
            $client = static::createClient();
            $client->request('GET', '/api/auth/login');
            $secure = $this->secureOf($client);
            $client->request('GET', (string) $client->getResponse()->headers->get('Location'));

            return $secure + $this->secureOf($client);
        } finally {
            $_ENV['FLOWKEY_COOKIE_SECURE'] = $before;
            self::ensureKernelShutdown();
        }
    }

    /** @return array<string, bool> */
    private function secureOf(KernelBrowser $client): array
    {
        $cookies = [];
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->isSecure();
        }

        return $cookies;
    }
}
