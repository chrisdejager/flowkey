<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Console;

use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use App\Library\Infrastructure\Console\ReadBudgetFillCommand;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\SpotifyTesting;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Reaching the reads' ceiling on fakes (a preview): the window filled with calls that leave it after some seconds. */
final class ReadBudgetFillCommandTest extends DatabaseTestCase
{
    #[Test]
    public function fill_takes_the_window_to_the_ceiling_with_calls_that_leave_it_after_the_seconds_given(): void
    {
        $this->connection()->executeStatement("INSERT INTO source_call (called_at) VALUES (now() - interval '1 hour')");
        $fill = $this->command();

        $before = time();
        self::assertSame(0, $fill->execute(['seconds' => '120']));

        self::assertSame(600, $this->connection()->fetchOne('SELECT count(*) FROM source_call'), 'SPOTIFY_READ_CEILING of api/.env');
        $leaves = $this->connection()->fetchOne("SELECT extract(epoch FROM min(called_at) + interval '1 day')::int FROM source_call");
        self::assertIsInt($leaves);
        self::assertGreaterThanOrEqual($before + 119, $leaves);
        self::assertLessThanOrEqual(time() + 121, $leaves);
        self::assertStringContainsString('Added 599 calls: library reads wait until', self::oneLine($fill));

        self::assertSame(0, $fill->execute(['seconds' => '120']));
        self::assertSame(600, $this->connection()->fetchOne('SELECT count(*) FROM source_call'));
        self::assertStringContainsString('Added 0 calls', self::oneLine($fill));
    }

    #[Test]
    #[TestWith(['0'])]
    #[TestWith(['86401'])]
    public function fill_refuses_seconds_outside_the_window(string $seconds): void
    {
        $fill = $this->command();

        self::assertSame(1, $fill->execute(['seconds' => $seconds]));

        self::assertStringContainsString('Seconds from 1 to 86400', self::oneLine($fill));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM source_call'));
    }

    #[Test]
    public function fill_refuses_any_source_but_the_fake_one(): void
    {
        // On main it would fill the real window and hold the DJ's reads back for nothing.
        $calls = new InMemorySourceCalls();
        $clock = new MockClock('2026-12-19T12:00:00+00:00');
        $output = new BufferedOutput();

        $exit = new ReadBudgetFillCommand(SpotifyTesting::budget($calls, $clock), $clock, 'spotify')(new SymfonyStyle(new ArrayInput([]), $output), 120);

        self::assertSame(1, $exit);
        self::assertStringContainsString('Only on the fake source (FLOWKEY_SOURCE=fake), not on spotify', (string) preg_replace('/\s+/', ' ', $output->fetch()));
        self::assertSame([], $calls->calls);
    }

    private function command(): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester(new Application(self::$kernel)->find('flowkey:read-budget:fill'));
    }

    private static function oneLine(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
