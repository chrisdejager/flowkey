<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A library read keeps its progress, which the reading screen and "Refresh" show: playlists read of all (the total is
 * known once the first step listed them), whether the DJ's Liked songs are read, and when the read last moved, so a
 * read whose worker died is taken over by the next request (LibraryRead::hasStalled). A read made before this migration
 * counts as moved when it last changed state.
 */
final class Version20261216000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'sync_run progress and updated_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE sync_run
                ADD playlists_total int CHECK (playlists_total >= 0),
                ADD playlists_done int NOT NULL DEFAULT 0 CHECK (playlists_done >= 0),
                ADD liked_songs_done boolean NOT NULL DEFAULT false,
                ADD updated_at timestamptz,
                ADD CHECK (playlists_done <= coalesce(playlists_total, 0))
            SQL);
        $this->addSql('UPDATE sync_run SET updated_at = coalesce(finished_at, started_at, queued_at)');
        $this->addSql('ALTER TABLE sync_run ALTER updated_at SET NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE sync_run DROP playlists_total, DROP playlists_done, DROP liked_songs_done, DROP updated_at');
    }
}
