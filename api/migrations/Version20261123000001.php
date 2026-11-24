<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Library\Infrastructure\SeededCurrentUser;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Slice 1: the seeded user and the playlist index (names, snapshot, editable, track count); items follow in slice 2.
 * Data model: docs/plans/phase-1-interaction/02-architecture.md, Data.
 */
final class Version20261123000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'app_user with the seeded user, playlist';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id uuid PRIMARY KEY)');
        // Phase 1 has no login: this one user is always the current one (SeededCurrentUser).
        $this->addSql('INSERT INTO app_user (id) VALUES (:id)', ['id' => SeededCurrentUser::ID]);

        $this->addSql(<<<'SQL'
            CREATE TABLE playlist (
                id uuid PRIMARY KEY,
                user_id uuid NOT NULL REFERENCES app_user (id),
                source text NOT NULL,
                external_id text NOT NULL,
                name text NOT NULL,
                snapshot_id text NOT NULL,
                editable boolean NOT NULL,
                items_known boolean NOT NULL,
                track_count integer NOT NULL CHECK (track_count >= 0),
                version integer NOT NULL DEFAULT 1,
                UNIQUE (user_id, source, external_id)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE playlist');
        $this->addSql('DROP TABLE app_user');
    }
}
