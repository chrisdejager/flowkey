<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The picker shows the DJ's playlists in their library's order (2026-12-19): each playlist keeps its place in the
 * latest listing of a library read. Null until a read places it (playlists indexed before this get theirs with the next
 * read); those come last.
 */
final class Version20261219000004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'playlist.source_position: its place in their library';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE playlist ADD source_position integer CHECK (source_position >= 0)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE playlist DROP source_position');
    }
}
