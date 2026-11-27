<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Console;

use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `make fixtures`: seed the fake source from the sample export, then refresh the index through the command bus.
 */
final class FixtureCommandsTest extends DatabaseTestCase
{
    private const string SAMPLE = '../fixtures/exportify-sample';

    #[Test]
    public function seed_then_refresh_indexes_the_twelve_sample_playlists_and_a_rerun_changes_nothing(): void
    {
        $seed = $this->command('flowkey:fake-source:seed');
        $refresh = $this->command('flowkey:index:refresh');

        self::assertSame(0, $seed->execute(['directory' => self::SAMPLE]));
        self::assertStringContainsString('The fake source holds the 12 playlists of ../fixtures/exportify-sample.', self::oneLine($seed));
        $store = self::getContainer()->get(FakeSourceStore::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertCount(12, $store->load()->playlists);

        self::assertSame(0, $refresh->execute([]));
        self::assertStringContainsString('The index holds 12 playlists.', self::oneLine($refresh));
        $versions = $this->connection()->fetchFirstColumn('SELECT version FROM playlist ORDER BY id');

        self::assertSame(0, $refresh->execute([]));
        self::assertSame($versions, $this->connection()->fetchFirstColumn('SELECT version FROM playlist ORDER BY id'));
        self::assertSame(12, $this->connection()->fetchOne('SELECT count(*) FROM playlist'));
    }

    #[Test]
    public function remove_item_changes_the_fake_source_behind_the_apps_back_and_the_next_refresh_sees_it(): void
    {
        $this->command('flowkey:fake-source:seed')->execute(['directory' => self::SAMPLE]);
        $this->command('flowkey:index:refresh')->execute([]);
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
