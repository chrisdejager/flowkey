<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The other entries of a playlist (a local file, an episode, a track Spotify removed) as rows to show between its
 * tracks, at their positions in the source (OtherEntryStore). Not playlist items: a playlist only holds tracks of its
 * own source. A playlist read before this migration that holds them has no rows yet: its snapshot id becomes one no
 * source hands out, so the next library read or refresh on return reads it again and writes them.
 */
final class Version20261216000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'playlist_other_entry';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE playlist_other_entry (
                playlist_id uuid NOT NULL REFERENCES playlist (id) ON DELETE CASCADE,
                position integer NOT NULL CHECK (position >= 0),
                kind text NOT NULL CHECK (kind IN ('local_file', 'episode', 'unavailable')),
                name text,
                made_by text,
                PRIMARY KEY (playlist_id, position),
                CHECK (kind <> 'unavailable' OR (name IS NULL AND made_by IS NULL))
            )
            SQL);
        $this->addSql("UPDATE playlist SET snapshot_id = 'read-again-for-other-entries' WHERE holds_other_entries");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE playlist_other_entry');
    }
}
