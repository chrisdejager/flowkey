<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account\Console;

use App\Account\Application\LogIn;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Account\UI\Console\DemoReset;
use App\Account\UI\Console\DemoResetFailed;
use App\Account\UI\Console\ResetDemoCommand;
use App\Account\UI\Console\TestDjRead;
use App\Account\UI\Schedule\ResetDemo;
use App\Account\UI\Schedule\ResetDemoHandler;
use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Application\Query\LibraryReadView;
use App\Library\Infrastructure\Fake\FakeSourceSeed;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Playback\Domain\PositionMs;
use App\Playback\Domain\TrackReference;
use App\Playback\Infrastructure\Fake\FakePlayer;
use App\Shared\Application\ActingUser;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\UserId;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\InMemorySourceCalls;
use App\Tests\Support\TestUser;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Shared\Application\Transaction;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * DemoReset, flowkey:demo:reset and the schedule's ResetDemoHandler, in seconds: the read of Test DJ's library is a
 * stand-in that ends as told (the whole reset with a real read is tests/Api/Account/DemoResetTest). The seed, the purge
 * and the window of calls are the real ones.
 */
final class DemoResetCommandTest extends DatabaseTestCase
{
    private InMemorySourceCalls $calls;
    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calls = new InMemorySourceCalls();
        $this->log = new TestHandler();
    }

    /** flowkey:demo:reset by hand. */
    #[Test]
    public function it_starts_the_fake_source_over_forgets_the_calls_reads_and_says_so(): void
    {
        $this->givenAVisitorAndACall();
        $output = new BufferedOutput();

        $code = new ResetDemoCommand($this->demoReset())(new SymfonyStyle(new ArrayInput([]), $output));

        self::assertSame(0, $code);
        self::assertStringContainsString('[OK] The demo is back to the made-up library: 159 playlists read for Test DJ.', self::oneLine($output->fetch()));
        self::assertCount(159, $this->store()->load()->playlists, 'the made-up library');
        self::assertSame(['Test DJ'], $this->connection()->fetchFirstColumn('SELECT display_name FROM app_user u JOIN source_account a ON a.user_id = u.id'), 'the visitor went, Test DJ logged in again');
        self::assertSame(0, $this->calls->countSince(new \DateTimeImmutable('-1 day')));
        self::assertFalse($this->somethingPlays(), 'the fake player forgot what the DJ played');
        self::assertSame([['message' => 'demo.reset', 'context' => ['playlists' => 159]]], $this->logged());
    }

    /** Every night in the worker. */
    #[Test]
    public function the_schedules_message_resets_it(): void
    {
        new ResetDemoHandler($this->demoReset())(new ResetDemo());

        self::assertCount(159, $this->store()->load()->playlists);
        self::assertCount(1, $this->logged());
    }

    /** Off fakes the purge and the seed would hit the DJ's real library's database: nothing happens. */
    #[Test]
    public function it_refuses_on_another_source_and_changes_nothing(): void
    {
        $this->givenAVisitorAndACall();
        $output = new BufferedOutput();

        $code = new ResetDemoCommand($this->demoReset(source: 'spotify'))(new SymfonyStyle(new ArrayInput([]), $output));

        self::assertSame(1, $code);
        self::assertStringContainsString('[ERROR] The demo resets only on the fake source (FLOWKEY_SOURCE=fake), not on spotify.', self::oneLine($output->fetch()));
        self::assertSame([], $this->store()->load()->playlists);
        self::assertSame(['visitor'], $this->connection()->fetchFirstColumn('SELECT display_name FROM app_user u JOIN source_account a ON a.user_id = u.id'));
        self::assertSame(1, $this->calls->countSince(new \DateTimeImmutable('-1 day')));
        self::assertTrue($this->somethingPlays());
        self::assertSame([], $this->logged());
    }

    /** A read that does not end done fails the reset, so the command and the worker say so; nothing is logged as reset. */
    #[Test]
    public function it_fails_when_the_djs_read_does_not_end_done(): void
    {
        $this->expectExceptionObject(new DemoResetFailed('Test DJ\'s read after the reset is failed (source_error).'));

        try {
            $this->demoReset(new LibraryReadView('failed', 3, 159, 159, false, '2026-12-21T02:00:00+00:00', 'source_error', null, null))();
        } finally {
            self::assertSame([], $this->logged());
        }
    }

    #[Test]
    public function a_read_still_on_its_way_names_no_error(): void
    {
        $this->expectExceptionObject(new DemoResetFailed('Test DJ\'s read after the reset is queued.'));

        $this->demoReset(new LibraryReadView('queued', 0, null, 0, false, '2026-12-21T02:00:00+00:00', null, null, null))();
    }

    private function givenAVisitorAndACall(): void
    {
        $this->service(LogIn::class)(FakeIdentityProvider::codeOf('visitor'), '');
        $this->calls->record(new \DateTimeImmutable(), new \DateTimeImmutable('-1 day'));
        $this->store()->save(new FakeSourceState([]));
        $this->service(ActingUser::class)->actAs(TestUser::id());
        $this->player()->setActiveDevice(true);
        $this->player()->play(new TrackReference('fake', 't1'), new PositionMs(0));
    }

    private function somethingPlays(): bool
    {
        $this->service(ActingUser::class)->actAs(TestUser::id());

        return null !== $this->player()->now();
    }

    private function player(): FakePlayer
    {
        return $this->service(FakePlayer::class);
    }

    /** The reset, its read of Test DJ's library ending as $read says (done by default), on $source. */
    private function demoReset(?LibraryReadView $read = null, string $source = 'fake'): DemoReset
    {
        $view = $read ?? new LibraryReadView('done', 159, 159, 159, true, '2026-12-21T02:00:03+00:00', null, null, null);
        $reads = new class($view) implements LibraryReadQuery {
            public function __construct(private readonly LibraryReadView $view)
            {
            }

            public function latest(UserId $user): LibraryReadView
            {
                return $this->view;
            }
        };
        $messenger = self::getContainer()->get('command.bus');
        self::assertInstanceOf(MessageBusInterface::class, $messenger);
        $testDjRead = new TestDjRead($this->service(LogIn::class), $this->service(CommandBus::class), $reads, $this->service(AudioLookupRepository::class),
            $this->service(Transaction::class), ['library_reads' => new InMemoryTransport()], $messenger, new NullLogger(), 1);

        return new DemoReset($this->service(FakeSourceSeed::class), $this->player(), $this->calls, $testDjRead, new Logger('app', [$this->log]), $source);
    }

    /** @return list<array{message: string, context: array<mixed>}> */
    private function logged(): array
    {
        return array_values(array_map(static fn ($record): array => ['message' => $record->message, 'context' => $record->context], $this->log->getRecords()));
    }

    private function store(): FakeSourceStore
    {
        return $this->service(FakeSourceStore::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /** SymfonyStyle wraps long lines; the assertions read the message as one line. */
    private static function oneLine(string $display): string
    {
        return (string) preg_replace('/\s+/', ' ', $display);
    }
}
