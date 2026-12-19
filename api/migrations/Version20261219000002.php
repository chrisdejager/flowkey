<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A library read can wait: when Spotify asks Flowkey to wait longer than a step waits, the read is `waiting` until
 * resumes_at, with its next step queued for then (LibraryRead::waitUntil). A waiting read is on its way, so it counts
 * for sync_run_active: a "Refresh" meanwhile queues nothing new.
 */
final class Version20261219000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sync_run state waiting and resumes_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sync_run DROP CONSTRAINT sync_run_state_check');
        $this->addSql(<<<'SQL'
            ALTER TABLE sync_run
                ADD resumes_at timestamptz,
                ADD CONSTRAINT sync_run_state_check CHECK (state IN ('queued', 'running', 'waiting', 'done', 'failed')),
                ADD CONSTRAINT sync_run_resumes_at_check CHECK ((state = 'waiting') = (resumes_at IS NOT NULL))
            SQL);
        $this->addSql('DROP INDEX sync_run_active');
        $this->addSql("CREATE UNIQUE INDEX sync_run_active ON sync_run (user_id) WHERE state IN ('queued', 'running', 'waiting')");
    }

    public function down(Schema $schema): void
    {
        // A waiting read goes back to running: its queued step still comes, and a running read stalls as before.
        $this->addSql("UPDATE sync_run SET state = 'running', resumes_at = NULL WHERE state = 'waiting'");
        $this->addSql('DROP INDEX sync_run_active');
        $this->addSql("CREATE UNIQUE INDEX sync_run_active ON sync_run (user_id) WHERE state IN ('queued', 'running')");
        $this->addSql('ALTER TABLE sync_run DROP CONSTRAINT sync_run_resumes_at_check, DROP CONSTRAINT sync_run_state_check, DROP resumes_at');
        $this->addSql("ALTER TABLE sync_run ADD CONSTRAINT sync_run_state_check CHECK (state IN ('queued', 'running', 'done', 'failed'))");
    }
}
