<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Slice 14: the DJ's BPM corrections, a factor per recording (spec, US10). Data model:
 * docs/plans/archive/phase-1-interaction/02-architecture.md.
 */
final class Version20261210000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'bpm_correction';
    }

    public function up(Schema $schema): void
    {
        // A factor, not a BPM: a new BPM from the provider stays corrected. No row is no correction (factor 1). Keyed by
        // user first, so the reads, which join one user's corrections, use the primary key.
        $this->addSql(<<<'SQL'
            CREATE TABLE bpm_correction (
                user_id uuid NOT NULL REFERENCES app_user (id),
                recording_id uuid NOT NULL REFERENCES recording (id),
                factor double precision NOT NULL CHECK (factor IN (0.5, 2)),
                version integer NOT NULL DEFAULT 1,
                PRIMARY KEY (user_id, recording_id)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE bpm_correction');
    }
}
