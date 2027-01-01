<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Phase 2, slice 1: users log in (app_user gets a name, source_account links a user to the account the DJ logs in with)
 * and library reads become runs (sync_run). The test data of phase 1 goes (Gate 1): the seeded user with everything
 * hanging on it, every row of the fake source, and the recordings left without a reference. Previews and local stacks
 * seed the fake source again at start. Data model: docs/plans/archive/phase-2-spotify/02-architecture.md, Data.
 */
final class Version20261215000001 extends AbstractMigration
{
    private const string SEEDED_USER = '019ab0c0-0000-7000-8000-000000000001';

    public function getDescription(): string
    {
        return 'phase 1 test data deleted; app_user name, source_account, sync_run';
    }

    public function up(Schema $schema): void
    {
        $seeded = ['seeded' => self::SEEDED_USER];
        // label_playlist and playlist_item go with their label or playlist (ON DELETE CASCADE).
        $this->addSql('DELETE FROM label WHERE user_id = :seeded', $seeded);
        $this->addSql('DELETE FROM bpm_correction WHERE user_id = :seeded', $seeded);
        $this->addSql('DELETE FROM found_on WHERE user_id = :seeded', $seeded);
        $this->addSql("DELETE FROM liked_song WHERE user_id = :seeded OR source = 'fake'", $seeded);
        $this->addSql("DELETE FROM playlist WHERE user_id = :seeded OR source = 'fake'", $seeded);
        $this->addSql("DELETE FROM playlist_item WHERE source = 'fake'");
        $this->addSql("DELETE FROM source_reference WHERE source = 'fake'");
        $this->addSql('DELETE FROM app_user WHERE id = :seeded', $seeded);
        $orphan = 'recording_id NOT IN (SELECT recording_id FROM source_reference)';
        $this->addSql("DELETE FROM audio_features WHERE {$orphan}");
        $this->addSql("DELETE FROM found_on WHERE {$orphan}");
        $this->addSql("DELETE FROM bpm_correction WHERE {$orphan}");
        $this->addSql('DELETE FROM recording WHERE id NOT IN (SELECT recording_id FROM source_reference)');

        // The default only fills rows that exist already; a new user always gets the name of the DJ's source profile.
        $this->addSql("ALTER TABLE app_user ADD display_name text NOT NULL DEFAULT ''");
        $this->addSql('ALTER TABLE app_user ALTER display_name DROP DEFAULT');
        $this->addSql('ALTER TABLE app_user ADD created_at timestamptz NOT NULL DEFAULT now()');

        // One-way door 1: our own user id; the source's id of the DJ's account lives only here.
        $this->addSql(<<<'SQL'
            CREATE TABLE source_account (
                user_id uuid NOT NULL REFERENCES app_user (id),
                source text NOT NULL,
                external_id text NOT NULL,
                PRIMARY KEY (user_id, source),
                UNIQUE (source, external_id)
            )
            SQL);

        // One-way door 5: a library read is a run in the database, not a process the web waits on.
        $this->addSql(<<<'SQL'
            CREATE TABLE sync_run (
                id uuid PRIMARY KEY,
                user_id uuid NOT NULL REFERENCES app_user (id),
                trigger text NOT NULL CHECK (trigger IN ('first_login', 'refresh')),
                state text NOT NULL CHECK (state IN ('queued', 'running', 'done', 'failed')),
                queued_at timestamptz NOT NULL,
                started_at timestamptz,
                finished_at timestamptz,
                error text,
                CHECK ((state IN ('done', 'failed')) = (finished_at IS NOT NULL)),
                CHECK ((state = 'failed') = (error IS NOT NULL))
            )
            SQL);
        // At most one read per user is on its way: a second "Refresh" meanwhile is a no-op.
        $this->addSql("CREATE UNIQUE INDEX sync_run_active ON sync_run (user_id) WHERE state IN ('queued', 'running')");
        $this->addSql('CREATE INDEX sync_run_user_queued ON sync_run (user_id, queued_at)');
    }

    public function down(Schema $schema): void
    {
        // The deleted test data does not come back: `make fixtures` and a login read the fake source again.
        $this->addSql('DROP TABLE sync_run');
        $this->addSql('DROP TABLE source_account');
        $this->addSql('ALTER TABLE app_user DROP created_at');
        $this->addSql('ALTER TABLE app_user DROP display_name');
    }
}
