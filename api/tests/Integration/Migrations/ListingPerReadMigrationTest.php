<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use App\Tests\Support\TestUser;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Version20261219000003: a read keeps its listing (sync_run_playlist) and where it is in it. A read on its way when it
 * runs kept no listing, so it lists anew; a finished read keeps its numbers. Taken back, the listing goes.
 */
final class ListingPerReadMigrationTest extends MigrationTestCase
{
    private const string RUNNING = '019ab0c0-4444-7000-8000-000000000001';
    private const string DONE = '019ab0c0-4444-7000-8000-000000000002';

    #[Test]
    public function a_read_on_its_way_lists_anew_and_a_finished_read_keeps_its_numbers(): void
    {
        $this->migrate('DoctrineMigrations\Version20261219000002');
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, started_at, finished_at, updated_at, playlists_total, playlists_done, liked_songs_done)
            VALUES (:running, :user, 'refresh', 'running', now(), now(), null, now(), 1503, 612, false),
                   (:done, :user, 'first_login', 'done', now(), now(), now(), now(), 1500, 1500, true)
            SQL, ['running' => self::RUNNING, 'done' => self::DONE, 'user' => TestUser::ID]);

        $this->migrate('latest');

        self::assertSame([
            [self::RUNNING, null, 0, 0, 0],
            [self::DONE, 1500, 1500, 1500, 0],
        ], $this->connection()->fetchAllNumeric('SELECT id, playlists_total, playlists_done, playlists_listed, listing_offset FROM sync_run ORDER BY id'));
    }

    #[Test]
    public function the_total_is_the_count_listed_once_the_listing_is_whole(): void
    {
        try {
            $this->connection()->executeStatement(<<<'SQL'
                INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at, playlists_total, playlists_listed)
                VALUES (:id, :user, 'refresh', 'queued', now(), now(), 3, 2)
                SQL, ['id' => self::RUNNING, 'user' => TestUser::ID]);
            self::fail('A total other than the count listed should be refused.');
        } catch (DriverException $refused) {
            self::assertStringContainsString('sync_run_listing_check', $refused->getMessage());
        }
    }

    #[Test]
    public function the_listing_goes_with_its_read_and_when_the_migration_is_taken_back(): void
    {
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at) VALUES (:id, :user, 'refresh', 'running', now(), now())
            SQL, ['id' => self::RUNNING, 'user' => TestUser::ID]);
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run_playlist (sync_run_id, n, source, external_id, name, snapshot_id, editable, items_known, track_count)
            VALUES (:id, 0, 'spotify', 'p1', 'One', 's1', true, true, 3)
            SQL, ['id' => self::RUNNING]);
        $this->connection()->executeStatement('DELETE FROM sync_run');
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM sync_run_playlist'), 'deleted with its read');

        $this->migrate('DoctrineMigrations\Version20261219000002');

        $schema = $this->connection()->createSchemaManager();
        self::assertFalse($schema->tablesExist(['sync_run_playlist']));
        self::assertFalse($schema->introspectTable('sync_run')->hasColumn('listing_offset'));
        self::assertFalse($schema->introspectTable('sync_run')->hasColumn('playlists_listed'));
    }
}
