<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Console;

use App\Library\Application\Port\OtherEntryKind;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `make fixtures` seeds the fake source from the sample export; `flowkey:library:read` reads it for a user in the
 * foreground, as the worker does.
 */
final class FixtureCommandsTest extends DatabaseTestCase
{
    private const string SAMPLE = '../fixtures/exportify-sample';

    #[Test]
    public function seed_then_read_indexes_the_sample_playlists_and_the_twelve_extra_and_a_rerun_changes_nothing(): void
    {
        $seed = $this->command('flowkey:fake-source:seed');
        $read = $this->command('flowkey:library:read');

        self::assertSame(0, $seed->execute(['directory' => self::SAMPLE]));
        self::assertStringContainsString('The fake source holds the 24 playlists of ../fixtures/exportify-sample.', self::oneLine($seed));
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertCount(24, $store->load()->playlists);

        self::assertSame(0, $read->execute(['user' => TestUser::ID]));
        self::assertStringContainsString('Read 24 playlists (24 new, 0 changed) and 29 Liked songs.', self::oneLine($read));
        $versions = $this->connection()->fetchFirstColumn('SELECT version FROM playlist ORDER BY id');

        self::assertSame(0, $read->execute(['user' => TestUser::ID]));
        self::assertStringContainsString('Read 24 playlists (0 new, 0 changed) and 29 Liked songs.', self::oneLine($read));
        self::assertSame($versions, $this->connection()->fetchFirstColumn('SELECT version FROM playlist ORDER BY id'));
        self::assertSame(24, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    /**
     * The preview's sample: the export plus extra-playlists.json, one set with a local file, an episode and a track
     * Spotify removed, each between tracks of the export (slice 8's greyed rows).
     */
    #[Test]
    public function seed_adds_the_extra_playlist_with_other_entries_to_the_library_sample(): void
    {
        $seed = $this->command('flowkey:fake-source:seed');

        self::assertSame(0, $seed->execute(['directory' => '../fixtures/library-sample']));
        self::assertStringContainsString('The fake source holds the 159 playlists of ../fixtures/library-sample.', self::oneLine($seed));
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        $state = $store->load();
        $friday = $state->playlist('perjantaitanssit_26_9_2025');
        self::assertSame('Perjantaitanssit 26.9.2025', $friday->name);
        $kinds = array_map(static fn (FakeItem $item): ?OtherEntryKind => $item->other, $friday->items);
        self::assertSame([1 => OtherEntryKind::LocalFile, 4 => OtherEntryKind::Episode, 7 => OtherEntryKind::Unavailable], array_filter($kinds));
        foreach (array_diff_key($friday->items, array_filter($kinds)) as $track) {
            self::assertTrue($state->hasTrack($track->track), $track->track.' is a track of the export');
        }
    }

    #[Test]
    public function read_refuses_a_user_id_that_is_no_uuid(): void
    {
        $read = $this->command('flowkey:library:read');

        self::assertSame(2, $read->execute(['user' => 'test-dj']));
        self::assertStringContainsString('A user id is a lowercase UUID, got "test-dj".', self::oneLine($read));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    #[Test]
    public function remove_item_changes_the_fake_source_behind_the_apps_back_and_the_next_refresh_sees_it(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);
        $this->command('flowkey:library:read')->execute(['user' => TestUser::ID]);
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        $before = $store->load()->playlist('perjantaitanssit_21_11_2026');

        $remove = $this->command('flowkey:fake-source:remove-item');
        self::assertSame(0, $remove->execute(['playlist' => 'perjantaitanssit_21_11_2026', 'position' => '2']));

        $after = $store->load()->playlist('perjantaitanssit_21_11_2026');
        self::assertCount(\count($before->items) - 1, $after->items);
        self::assertNotSame($before->snapshot, $after->snapshot);
        self::assertStringContainsString('Removed item 2 of perjantaitanssit_21_11_2026', self::oneLine($remove));
        self::assertSame($before->snapshot, $this->connection()->fetchOne("SELECT snapshot_id FROM playlist WHERE external_id = 'perjantaitanssit_21_11_2026'"), 'the index does not know');
    }

    #[Test]
    public function remove_item_fails_for_a_position_outside_the_playlist(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);

        $remove = $this->command('flowkey:fake-source:remove-item');

        self::assertSame(1, $remove->execute(['playlist' => 'perjantaitanssit_21_11_2026', 'position' => '999']));
        self::assertStringContainsString('has no item at position 999', self::oneLine($remove));
    }

    #[Test]
    public function busy_makes_the_fake_source_busy_for_some_seconds_and_zero_ends_it(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        $busy = $this->command('flowkey:fake-source:busy');

        $before = time();
        self::assertSame(0, $busy->execute(['seconds' => '300']));

        $until = $store->load()->busyUntil;
        self::assertNotNull($until);
        self::assertGreaterThanOrEqual($before + 300, $until->getTimestamp());
        self::assertLessThanOrEqual(time() + 301, $until->getTimestamp());
        self::assertSame('000000', $until->format('u'), 'a whole second');
        self::assertStringContainsString(\sprintf('The fake source is busy until %s', $until->format(\DATE_ATOM)), self::oneLine($busy));
        self::assertCount(24, $store->load()->playlists, 'the library stays as it is');

        self::assertSame(0, $busy->execute(['seconds' => '0']));
        self::assertNull($store->load()->busyUntil);
        self::assertStringContainsString('The fake source is no longer busy.', self::oneLine($busy));
    }

    #[Test]
    public function busy_refuses_seconds_below_zero(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);
        $busy = $this->command('flowkey:fake-source:busy');

        self::assertSame(1, $busy->execute(['seconds' => '-1']));
        self::assertStringContainsString('Seconds from 0 on', self::oneLine($busy));
    }

    private function command(string $name): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester(new Application(self::$kernel)->find($name));
    }

    /** SymfonyStyle wraps long lines; the assertions read the message as one line. */
    private static function oneLine(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
