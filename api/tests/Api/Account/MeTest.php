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
    public function her_name_on_test_data_and_her_library_reading_until_a_read_is_done(): void
    {
        $this->client->request('GET', '/api/me');

        self::assertResponseIsSuccessful();
        self::assertSame(['name' => TestUser::NAME, 'testData' => true, 'library' => 'reading'], $this->json());
    }

    #[Test]
    public function her_library_is_ready_once_a_read_is_done_also_while_the_next_one_runs(): void
    {
        $connection = $this->service(Connection::class);
        $connection->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at, finished_at, error) VALUES
                ('019ab0c0-4444-7000-8000-000000000001', :user, 'first_login', 'failed', now(), now(), now(), 'source_error'),
                ('019ab0c0-4444-7000-8000-000000000002', :user, 'refresh', 'done', now(), now(), now(), null),
                ('019ab0c0-4444-7000-8000-000000000003', :user, 'refresh', 'running', now(), now(), null, null)
            SQL, ['user' => TestUser::ID]);

        $this->client->request('GET', '/api/me');

        self::assertSame('ready', $this->json()['library']);
    }

    #[Test]
    public function a_failed_read_is_no_read(): void
    {
        $this->service(Connection::class)->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at, finished_at, error)
            VALUES ('019ab0c0-4444-7000-8000-000000000001', :user, 'first_login', 'failed', now(), now(), now(), 'source_error')
            SQL, ['user' => TestUser::ID]);

        $this->client->request('GET', '/api/me');

        self::assertSame('reading', $this->json()['library']);
    }

    #[Test]
    public function a_user_who_is_gone_is_logged_out(): void
    {
        $this->service(Connection::class)->executeStatement('DELETE FROM app_user');

        $this->client->request('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }
}
