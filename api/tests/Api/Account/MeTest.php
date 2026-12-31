<?php

declare(strict_types=1);

namespace App\Tests\Api\Account;

use App\Tests\Api\ApiTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/me: what the web asks first. */
final class MeTest extends ApiTestCase
{
    #[Test]
    public function without_a_session_nobody_is_logged_in(): void
    {
        $this->logOut();

        $this->client->request('GET', '/api/me', server: ['HTTP_X_REQUEST_ID' => 'me-401']);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['error' => 'not_logged_in', 'requestId' => 'me-401'], $this->json());
    }

    #[Test]
    public function the_djs_name_on_test_data(): void
    {
        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
        self::assertSame(['name' => TestUser::NAME, 'testData' => true, 'demo' => false], $this->json());
    }

    /** FLOWKEY_DEMO: the public demo, whose banner says that it goes back every night. */
    #[Test]
    public function on_the_demo(): void
    {
        $before = $_ENV['FLOWKEY_DEMO'] ?? null;
        $_ENV['FLOWKEY_DEMO'] = 'true';
        try {
            self::ensureKernelShutdown();
            $this->client = static::createClient();
            $this->logIn();

            $this->client->request('GET', '/api/me');

            self::assertResponseIsSuccessful();
            self::assertSame(['name' => TestUser::NAME, 'testData' => true, 'demo' => true], $this->json());
        } finally {
            $_ENV['FLOWKEY_DEMO'] = $before;
            self::ensureKernelShutdown();
        }
    }

    #[Test]
    public function a_user_who_is_gone_is_logged_out(): void
    {
        $this->service(Connection::class)->executeStatement('DELETE FROM app_user');

        $this->client->request('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }
}
