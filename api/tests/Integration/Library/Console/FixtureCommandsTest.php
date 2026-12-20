<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Console;

use App\Account\Application\LogIn;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `make fixtures` seeds the fake source with the made-up library (and then reads it for Test DJ:
 * ReadForTestDjCommandTest); the tests and make e2e seed it from the sample export; `flowkey:library:read` reads it for
 * a user in the foreground, as the worker does.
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

    /** Without a directory: the made-up library (SampleLibrary), which make fixtures then reads for Test DJ. */
    #[Test]
    public function seed_without_a_directory_holds_the_made_up_library(): void
    {
        $seed = $this->command('flowkey:fake-source:seed');

        self::assertSame(0, $seed->execute([]));

        self::assertStringContainsString('The fake source holds the 159 playlists of the made-up library.', self::oneLine($seed));
        self::assertCount(159, $this->store()->load()->playlists);
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM sync_run'), 'nobody has read it yet');
    }

    /** A seed starts the fake source over: what anyone read from the state before goes, and so do the fake users. */
    #[Test]
    public function every_seed_removes_what_was_read_from_the_fake_source_before_and_its_users(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);
        $this->command('flowkey:library:read')->execute(['user' => TestUser::ID]);
        $logIn = self::getContainer()->get(LogIn::class);
        self::assertInstanceOf(LogIn::class, $logIn);
        $logIn(FakeIdentityProvider::codeOf(FakeIdentityProvider::TEST_DJ), 'verifier');

        $this->command('flowkey:fake-source:seed')->execute([]);

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM source_account'), 'Test DJ logs in for the first time again');

        $this->command('flowkey:library:read')->execute(['user' => TestUser::ID]);
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);

        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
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

    private function store(): FakeSourceStore
    {
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);

        return $store;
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
