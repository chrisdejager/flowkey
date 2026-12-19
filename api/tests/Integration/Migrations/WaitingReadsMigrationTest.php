<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Support\TestUser;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Version20261219000002: a read can wait (state waiting, resumes_at), and a waiting read counts as on its way. Taken
 * back, a waiting read goes back to running, so the schema before it holds every row.
 */
final class WaitingReadsMigrationTest extends MigrationTestCase
{
    #[Test]
    public function a_waiting_read_is_on_its_way_and_goes_back_to_running_when_the_migration_is_taken_back(): void
    {
        $this->migrate(WaitReasonMigrationTest::BEFORE);
        $this->insertRead('019ab0c0-4444-7000-8000-000000000001', "'waiting'", "now() + interval '1 hour'");

        self::assertSame(0, $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at)
            VALUES ('019ab0c0-4444-7000-8000-000000000002', :user, 'refresh', 'queued', now(), now())
            ON CONFLICT DO NOTHING
            SQL, ['user' => TestUser::ID]), 'one read on its way per user');

        $this->migrate('DoctrineMigrations\Version20261219000001');

        self::assertSame([['running', null]], $this->connection()->fetchAllNumeric('SELECT state, finished_at FROM sync_run'));
        self::assertFalse($this->connection()->createSchemaManager()->introspectTable('sync_run')->hasColumn('resumes_at'));
    }

    #[Test]
    public function only_a_waiting_read_has_a_moment_to_go_on(): void
    {
        $this->migrate(WaitReasonMigrationTest::BEFORE);
        foreach ([["'waiting'", 'null'], ["'running'", 'now()']] as $n => [$state, $resumesAt]) {
            try {
                $this->insertRead(\sprintf('019ab0c0-4444-7000-8000-00000000001%d', $n), $state, $resumesAt);
                self::fail(\sprintf('A %s read with resumes_at %s should be refused.', $state, $resumesAt));
            } catch (DriverException $refused) {
                self::assertStringContainsString('sync_run_resumes_at_check', $refused->getMessage());
            }
        }
    }

    private function insertRead(string $id, string $state, string $resumesAt): void
    {
        $this->connection()->executeStatement(<<<SQL
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, started_at, updated_at, resumes_at)
            VALUES (:id, :user, 'first_login', {$state}, now(), now(), now(), {$resumesAt})
            SQL, ['id' => $id, 'user' => TestUser::ID]);
    }
}
