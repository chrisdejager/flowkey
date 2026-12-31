<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A library read lists the DJ's playlists once, page by page over its steps, and keeps the listing until it ends
 * (sync_run_playlist, deleted with the read's end); its steps read on from there. Before, every step listed them all
 * again. listing_offset is where the next page starts in the source, playlists_listed how many the pages so far hold;
 * playlists_total is set once the listing is whole, to that count.
 */
final class Version20261219000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'One listing per library read: sync_run_playlist, sync_run.listing_offset and playlists_listed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE sync_run
                ADD listing_offset integer NOT NULL DEFAULT 0 CHECK (listing_offset >= 0),
                ADD playlists_listed integer NOT NULL DEFAULT 0 CHECK (playlists_listed >= 0)
            SQL);
        // A read on its way kept no listing (every step listed again): its next step lists anew and reads from the first
        // playlist on, past the ones that are current.
        $this->addSql("UPDATE sync_run SET playlists_total = NULL, playlists_done = 0 WHERE state IN ('queued', 'running', 'waiting')");
        $this->addSql('UPDATE sync_run SET playlists_listed = playlists_total WHERE playlists_total IS NOT NULL');
        $this->addSql('ALTER TABLE sync_run ADD CONSTRAINT sync_run_listing_check CHECK (playlists_total IS NULL OR playlists_total = playlists_listed)');
        $this->addSql(<<<'SQL'
            CREATE TABLE sync_run_playlist (
                sync_run_id uuid NOT NULL REFERENCES sync_run (id) ON DELETE CASCADE,
                n integer NOT NULL CHECK (n >= 0),
                source text NOT NULL,
                external_id text NOT NULL,
                name text NOT NULL,
                snapshot_id text NOT NULL,
                editable boolean NOT NULL,
                items_known boolean NOT NULL,
                track_count integer NOT NULL CHECK (track_count >= 0),
                PRIMARY KEY (sync_run_id, n)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        // Before this, every step listed again: a read on its way lists once more and goes on.
        $this->addSql('DROP TABLE sync_run_playlist');
        $this->addSql('ALTER TABLE sync_run DROP CONSTRAINT sync_run_listing_check, DROP listing_offset, DROP playlists_listed');
    }
}
