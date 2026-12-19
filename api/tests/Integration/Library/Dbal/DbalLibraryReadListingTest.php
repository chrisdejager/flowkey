<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Port\SourcePlaylist;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Dbal\DbalLibraryReadListing;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

final class DbalLibraryReadListingTest extends DatabaseTestCase
{
    private const string READ = '019ab0c0-4444-7000-8000-000000000001';
    private const string OTHER_READ = '019ab0c0-4444-7000-8000-000000000002';

    #[Test]
    public function the_pages_kept_come_back_in_order_by_their_place_from_any_place_on(): void
    {
        $this->givenReads();
        $listing = new DbalLibraryReadListing($this->connection());
        $one = self::listed('one', 'One', true, 3);
        $two = new SourcePlaylist(new PlaylistReference(Source::Spotify, 'two'), 'Two (by another DJ)', new SnapshotId('s2'), false, false, 0);
        $three = self::listed('three', 'Three', true, 12);

        $listing->keep(self::read(), 2, [$three]);
        $listing->keep(self::read(), 0, [$one, $two]);
        $listing->keep(LibraryReadId::fromString(self::OTHER_READ), 0, [$three]);

        self::assertEquals([0 => $one, 1 => $two, 2 => $three], iterator_to_array($listing->from(self::read(), 0)));
        self::assertEquals([1 => $two, 2 => $three], iterator_to_array($listing->from(self::read(), 1)));
        self::assertSame([], iterator_to_array($listing->from(self::read(), 3)));
    }

    #[Test]
    public function a_page_kept_again_replaces_its_places(): void
    {
        $this->givenReads();
        $listing = new DbalLibraryReadListing($this->connection());
        $listing->keep(self::read(), 0, [self::listed('one', 'One', true, 3)]);
        $renamed = new SourcePlaylist(new PlaylistReference(Source::Fake, 'uno'), 'Uno', new SnapshotId('s9'), false, false, 4);

        $listing->keep(self::read(), 0, [$renamed]);

        self::assertEquals([0 => $renamed], iterator_to_array($listing->from(self::read(), 0)));
    }

    #[Test]
    public function the_listing_goes_with_its_read(): void
    {
        $this->givenReads();
        new DbalLibraryReadListing($this->connection())->keep(self::read(), 0, [self::listed('one', 'One', true, 3)]);

        $this->connection()->executeStatement('DELETE FROM sync_run WHERE id = :id', ['id' => self::READ]);

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM sync_run_playlist'));
    }

    private function givenReads(): void
    {
        $this->connection()->executeStatement(<<<'SQL'
            INSERT INTO sync_run (id, user_id, trigger, state, queued_at, updated_at, finished_at)
            VALUES (:read, :user, 'refresh', 'running', now(), now(), null), (:other, :user, 'refresh', 'done', now(), now(), now())
            SQL, ['read' => self::READ, 'other' => self::OTHER_READ, 'user' => TestUser::ID]);
    }

    private static function read(): LibraryReadId
    {
        return LibraryReadId::fromString(self::READ);
    }

    private static function listed(string $id, string $name, bool $editable, int $tracks): SourcePlaylist
    {
        return new SourcePlaylist(new PlaylistReference(Source::Spotify, $id), $name, new SnapshotId('s1'), $editable, true, $tracks);
    }
}
