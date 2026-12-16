<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

/**
 * Version20261216000003 on playlists read before it: one that holds other entries has no rows for them yet, so its
 * snapshot id is made one no source hands out, and the next library read or refresh reloads it with its rows.
 */
final class OtherEntryRowsMigrationTest extends MigrationTestCase
{
    #[Test]
    public function a_playlist_holding_other_entries_is_read_again_and_others_are_left_as_they_are(): void
    {
        $this->migrate('DoctrineMigrations\Version20261216000002');
        foreach ([['with_local', true], ['plain', false]] as [$name, $holdsOtherEntries]) {
            $this->connection()->executeStatement(
                "INSERT INTO playlist (id, user_id, source, external_id, name, snapshot_id, editable, items_known, track_count, holds_other_entries)
                 VALUES (gen_random_uuid(), :user, 'spotify', :name, :name, 's', true, true, 2, :holds)",
                ['user' => TestUser::ID, 'name' => $name, 'holds' => $holdsOtherEntries ? 'true' : 'false']);
        }

        $this->migrate('latest');

        self::assertSame([['plain', 's'], ['with_local', 'read-again-for-other-entries']],
            $this->connection()->fetchAllNumeric('SELECT name, snapshot_id FROM playlist ORDER BY name'));
    }
}
