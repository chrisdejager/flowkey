<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A waiting read says why it waits (LibraryRead::waitReason): the source asked Flowkey to wait (source_busy), or the
 * reads used their share of the day's calls (budget). Set exactly while it waits, like resumes_at; a read waiting when
 * this runs waits for the source, the only reason there was.
 */
final class Version20261219000006 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sync_run.wait_reason: why a read waits';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE sync_run ADD wait_reason text CONSTRAINT sync_run_wait_reason_known CHECK (wait_reason IN ('source_busy', 'budget'))");
        $this->addSql("UPDATE sync_run SET wait_reason = 'source_busy' WHERE state = 'waiting'");
        $this->addSql("ALTER TABLE sync_run ADD CONSTRAINT sync_run_wait_reason_check CHECK ((state = 'waiting') = (wait_reason IS NOT NULL))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sync_run DROP wait_reason');
    }
}
