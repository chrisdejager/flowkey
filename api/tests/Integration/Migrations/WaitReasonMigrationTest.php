<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Support\TestUser;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Version20261219000006: a waiting read says why (sync_run.wait_reason), set exactly while it waits. A read waiting when
 * it runs waits for the source; taken back, the column goes.
 */
final class WaitReasonMigrationTest extends MigrationTestCase
{
    public const string BEFORE = 'DoctrineMigrations\Version20261219000005';

    #[Test]
    public function a_read_waiting_when_it_runs_waits_for_the_source_and_taken_back_the_reason_goes(): void
    {
        $this->migrate(self::BEFORE);
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, started_at, updated_at, finished_at, resumes_at)
            VALUES ('019ab0c0-4444-7000-8000-000000000001', :user, 'refresh', 'waiting', now(), now(), now(), null, now() + interval '1 hour'),
                   ('019ab0c0-4444-7000-8000-000000000002', :other, 'refresh', 'done', now(), now(), now(), now(), null)
            SQL, ['user' => TestUser::ID, 'other' => $this->otherUser()]);

        $this->migrate('latest');

        self::assertSame([['waiting', 'source_busy'], ['done', null]], $this->connection()->fetchAllNumeric('SELECT state, wait_reason FROM sync_run ORDER BY id'));

        $this->migrate(self::BEFORE);
        self::assertFalse($this->connection()->createSchemaManager()->introspectTable('sync_run')->hasColumn('wait_reason'));
    }

    #[Test]
    public function only_a_waiting_read_has_a_reason_and_only_a_known_one(): void
    {
        foreach ([
            ["'waiting'", 'now()', 'null', 'sync_run_wait_reason_check'],
            ["'running'", 'null', "'budget'", 'sync_run_wait_reason_check'],
            ["'waiting'", 'now()', "'tired'", 'sync_run_wait_reason_known'],
        ] as $n => [$state, $resumesAt, $reason, $check]) {
            try {
                $this->connection()->executeStatement(<<<SQL
                    INSERT INTO sync_run (id, user_id, trigger, state, queued_at, started_at, updated_at, resumes_at, wait_reason)
                    VALUES (:id, :user, 'refresh', {$state}, now(), now(), now(), {$resumesAt}, {$reason})
                    SQL, ['id' => \sprintf('019ab0c0-4444-7000-8000-00000000001%d', $n), 'user' => TestUser::ID]);
                self::fail(\sprintf('A %s read with wait_reason %s should be refused.', $state, $reason));
            } catch (DriverException $refused) {
                self::assertStringContainsString($check, $refused->getMessage());
            }
        }
    }

    private function otherUser(): string
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);

        return self::OTHER_USER;
    }
}
