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
