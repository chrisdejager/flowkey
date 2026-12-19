<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

/**
 * Version20261216000002 on playlists read before it: one holds other entries when the source counted more entries
 * than the index has items (the track count is the source's, local files and episodes included).
 */
final class OtherEntriesMigrationTest extends MigrationTestCase
{
    #[Test]
    public function a_playlist_the_source_counted_more_entries_of_than_its_items_holds_other_entries(): void
    {
        $this->migrate('DoctrineMigrations\Version20261216000001');
        $this->connection()->executeStatement("INSERT INTO source_reference (source, external_id, recording_id) VALUES ('spotify', 't1', :r)",
            ['r' => $this->recording()]);
        foreach ([['with_local', true, 2], ['plain', true, 1], ['followed', false, 5]] as [$name, $itemsKnown, $trackCount]) {
            $this->connection()->executeStatement(
                "INSERT INTO playlist (id, user_id, source, external_id, name, snapshot_id, editable, items_known, track_count)
                 VALUES (gen_random_uuid(), :user, 'spotify', :name, :name, 's', true, :known, :count)",
                ['user' => TestUser::ID, 'name' => $name, 'known' => $itemsKnown ? 'true' : 'false', 'count' => $trackCount]);
        }
        $this->connection()->executeStatement("INSERT INTO playlist_item (playlist_id, position, source, external_id)
            SELECT id, 0, 'spotify', 't1' FROM playlist WHERE items_known");

        $this->migrate('latest');

        self::assertSame([['followed', false], ['plain', false], ['with_local', true]],
            $this->connection()->fetchAllNumeric('SELECT name, holds_other_entries FROM playlist ORDER BY name'));
    }

    private function recording(): string
    {
        $id = '019ab0c0-3333-7000-8000-000000000009';
        $this->connection()->executeStatement("INSERT INTO recording (id, title, artists, duration_ms) VALUES (:id, 'T', '{A}', 1000)", ['id' => $id]);

        return $id;
    }
}
