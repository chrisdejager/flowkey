<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A playlist knows whether its source holds entries that are no track of it (a local file, an episode, a track Spotify
 * took away): the index leaves them out, so its positions are not the source's, and Flowkey does not change such a
 * playlist (Playlist::holdsOtherEntries). A playlist read before this migration holds them when the source counted more
 * entries than the index has items: the track count is the source's, other entries included.
 */
final class Version20261216000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'playlist.holds_other_entries';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE playlist
                ADD holds_other_entries boolean NOT NULL DEFAULT false,
                ADD CHECK (items_known OR NOT holds_other_entries)
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE playlist p SET holds_other_entries = true
            WHERE p.items_known AND p.track_count > (SELECT count(*) FROM playlist_item i WHERE i.playlist_id = p.id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE playlist DROP holds_other_entries');
    }
}
