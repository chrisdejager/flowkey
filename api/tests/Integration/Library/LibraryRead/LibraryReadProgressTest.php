<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\LibraryRead;

use App\Library\Application\Command\LibraryReadProgress;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\ReadFinished;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Infrastructure\Dbal\DbalLibraryReadListing;
use App\Library\Infrastructure\Doctrine\DoctrineLibraryReadRepository;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;

/** The progress of a read the worker runs in steps: its listing and counts kept in the database, between steps. */
final class LibraryReadProgressTest extends DatabaseTestCase
{
    private DoctrineLibraryReadRepository $reads;
    private LibraryReadId $id;
    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $this->reads = new DoctrineLibraryReadRepository($doctrine);
        $this->clock = new MockClock('2026-12-19T10:00:00Z');
        $read = LibraryRead::queued($this->reads->nextId(), TestUser::id(), ReadTrigger::Refresh, $this->clock->now());
        $this->reads->add($read);
        $this->id = $read->id();
        $running = $this->reads->get($this->id);
        $running->started($this->clock->now());
        $this->reads->save($running);
    }

    #[Test]
    public function the_pages_listed_are_kept_with_where_the_next_one_starts_until_the_last_makes_the_listing_whole(): void
    {
        self::assertSame(0, $this->progress()->listingOffset());

        $this->progress()->listedPage(new SourcePlaylistPage([self::listed('one'), self::listed('two')], 3, 2));
        $this->entityManager()->clear(); // a next step
        self::assertSame(2, $this->progress()->listingOffset());

        $this->progress()->listedPage(new SourcePlaylistPage([self::listed('three')], 3, null));
        $this->entityManager()->clear();

        self::assertNull($this->progress()->listingOffset());
        self::assertSame(3, $this->progress()->playlistsTotal());
        self::assertSame(['one', 'two', 'three'], $this->toRead());
        self::assertSame([0, 1, 2], array_keys(iterator_to_array($this->progress()->toRead())));
    }

    #[Test]
    public function reading_goes_on_from_the_playlists_read_so_far(): void
    {
        $this->progress()->listedPage(new SourcePlaylistPage([self::listed('one'), self::listed('two'), self::listed('three')], 3, null));

        $this->progress()->playlistsRead(2);
        $this->entityManager()->clear();

        self::assertSame([2 => 'three'], array_map(static fn (SourcePlaylist $playlist): string => $playlist->reference->externalId,
            iterator_to_array($this->progress()->toRead())));
        self::assertSame(2, $this->reads->get($this->id)->playlistsDone());
    }

    #[Test]
    public function the_total_is_not_known_before_the_listing_is_whole(): void
    {
        $this->progress()->listedPage(new SourcePlaylistPage([self::listed('one')], 3, 1));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The listing of library read %s is not whole yet.', $this->id->toString()));
        $this->progress()->playlistsTotal();
    }

    #[Test]
    public function a_page_for_a_read_taken_over_meanwhile_is_refused_and_not_kept(): void
    {
        // A request (another process) took it over while this worker listed: the worker's entity manager still holds
        // the run as running, so the page must read the run afresh.
        $this->progress()->listedPage(new SourcePlaylistPage([self::listed('one')], 2, 1));
        $this->connection()->executeStatement("UPDATE sync_run SET state = 'failed', error = 'stalled', finished_at = updated_at");
        $this->connection()->executeStatement('DELETE FROM sync_run_playlist');

        try {
            $this->progress()->listedPage(new SourcePlaylistPage([self::listed('two')], 2, null));
            self::fail('A finished read should refuse the page.');
        } catch (ReadFinished) {
        }

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM sync_run_playlist'));
    }

    /** @return list<string> */
    private function toRead(): array
    {
        return array_values(array_map(static fn (SourcePlaylist $playlist): string => $playlist->reference->externalId,
            iterator_to_array($this->progress()->toRead())));
    }

    private function progress(): LibraryReadProgress
    {
        return new LibraryReadProgress($this->reads, new DbalLibraryReadListing($this->connection()), new DbalTransaction($this->connection()),
            $this->id, $this->clock);
    }

    private static function listed(string $id): SourcePlaylist
    {
        return new SourcePlaylist(new PlaylistReference(Source::Fake, $id), ucfirst($id), new SnapshotId('s1'), true, true, 1);
    }
}
