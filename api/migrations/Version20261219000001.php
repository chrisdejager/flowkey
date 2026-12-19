<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The table of the doctrine_dbal cache adapter (config/packages/cache.yaml, pool spotify.block_cache: when Spotify
 * blocks Flowkey until), made here instead of by the adapter on its first write, so the schema changes only through
 * migrations. Same columns as the adapter's own createTable() on PostgreSQL.
 */
final class Version20261219000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'cache_items';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE cache_items (
                item_id varchar(255) NOT NULL PRIMARY KEY,
                item_data bytea NOT NULL,
                item_lifetime integer DEFAULT NULL,
                item_time integer NOT NULL
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE cache_items');
    }
}
