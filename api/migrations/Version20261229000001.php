<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The key/BPM lookup's state (AudioLookup): one row for the instance, as key and BPM belong to the recording, not to a
 * user. It starts idle; the first read queues it. A waiting lookup (a busy or failing key/BPM source) says until when
 * and why, exactly while it waits.
 */
final class Version20261229000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'audio_lookup: the key/BPM lookup, one row';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE audio_lookup (
                id smallint PRIMARY KEY CHECK (id = 1),
                state text NOT NULL CHECK (state IN ('idle', 'queued', 'running', 'waiting')),
                resumes_at timestamptz,
                wait_reason text CHECK (wait_reason IN ('source_busy', 'source_down')),
                updated_at timestamptz NOT NULL,
                CHECK ((state = 'waiting') = (resumes_at IS NOT NULL)),
                CHECK ((state = 'waiting') = (wait_reason IS NOT NULL))
            )
            SQL);
        // Whole seconds, as Doctrine reads a timestamp.
        $this->addSql("INSERT INTO audio_lookup (id, state, updated_at) VALUES (1, 'idle', date_trunc('second', now()))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audio_lookup');
    }
}
