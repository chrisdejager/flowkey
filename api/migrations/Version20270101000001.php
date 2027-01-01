<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** A library read can be started by the schedule `nightly` too (ReadTrigger::Nightly). */
final class Version20270101000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sync_run.trigger: nightly';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sync_run DROP CONSTRAINT sync_run_trigger_check');
        $this->addSql("ALTER TABLE sync_run ADD CONSTRAINT sync_run_trigger_check CHECK (trigger IN ('first_login', 'refresh', 'nightly'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE sync_run SET trigger = 'refresh' WHERE trigger = 'nightly'");
        $this->addSql('ALTER TABLE sync_run DROP CONSTRAINT sync_run_trigger_check');
        $this->addSql("ALTER TABLE sync_run ADD CONSTRAINT sync_run_trigger_check CHECK (trigger IN ('first_login', 'refresh'))");
    }
}
