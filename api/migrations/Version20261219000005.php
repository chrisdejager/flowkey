<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Every call to the music source, one row each, for the rolling 24-hour window of its daily quota
 * (Shared\Infrastructure\CallBudget): library reads stop at a ceiling, so the rest stays free for the DJ's own actions.
 * A call deletes the rows that left the window; the index serves both that and the count.
 */
final class Version20261219000005 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'source_call: the calls to the source in the last 24 hours';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE source_call (called_at timestamptz NOT NULL)');
        $this->addSql('CREATE INDEX source_call_called_at ON source_call (called_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE source_call');
    }
}
