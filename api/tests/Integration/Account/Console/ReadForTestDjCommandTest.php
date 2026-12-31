<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account\Console;

use App\Account\Application\LogIn;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Account\UI\Console\ReadForTestDjCommand;
use App\Account\UI\Console\TestDjRead;
use App\Library\Application\Command\QueueLibraryRead;
use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Application\Query\LibraryReadView;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use App\Shared\Domain\UserId;
use App\Shared\Infrastructure\SourceCalls;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\Worker;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Shared\Application\Transaction;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * `make fixtures` after the seed: Test DJ logs in and their library is read in the foreground, as a finished read, so
 * their demo login lands in a library that is ready and queues nothing.
 */
final class ReadForTestDjCommandTest extends DatabaseTestCase
{
    /** Calls of earlier seeds are forgotten, so a full window does not leave the read waiting. */
    #[Test]
    public function it_reads_the_made_up_library_for_test_dj_as_a_finished_read_and_the_djs_demo_login_queues_none(): void
    {
        $this->command('flowkey:fake-source:seed')->execute([]);
        $this->connection()->executeStatement('INSERT INTO source_call (called_at) SELECT now() FROM generate_series(1, 600)');
        $read = $this->command('flowkey:fake-source:read-for-test-dj');

        self::assertSame(0, $read->execute([]));

        self::assertStringContainsString('Test DJ\'s library is read: 159 playlists and their Liked songs.', self::oneLine($read->getDisplay()));
        $user = $this->connection()->fetchOne("SELECT user_id FROM source_account WHERE source = 'fake' AND external_id = :dj", ['dj' => FakeIdentityProvider::TEST_DJ]);
        self::assertIsString($user);
        self::assertSame([['state' => 'done', 'trigger' => 'first_login']], $this->connection()->fetchAllAssociative('SELECT state, trigger FROM sync_run WHERE user_id = :user', ['user' => $user]));
        self::assertSame(159, $this->connection()->fetchOne('SELECT count(*) FROM playlist WHERE user_id = :user', ['user' => $user]));
        self::assertSame(300, $this->connection()->fetchOne('SELECT count(*) FROM liked_song WHERE user_id = :user', ['user' => $user]));
        self::assertLessThan(600, $this->connection()->fetchOne('SELECT count(*) FROM source_call'), 'only the calls of this read');
        self::assertSame(0, Worker::queued(self::getContainer()));
        self::assertSame(0, Worker::queued(self::getContainer(), 'audio_lookups'));
        self::assertSame('idle', $this->connection()->fetchOne('SELECT state FROM audio_lookup'), 'the key/BPM lookup ran in the foreground too');
        self::assertSame(0, $this->connection()->fetchOne(<<<'SQL'
            SELECT count(*) FROM source_reference sr
            WHERE NOT EXISTS (SELECT 1 FROM audio_features af WHERE af.recording_id = sr.recording_id)
              AND (EXISTS (SELECT 1 FROM liked_song l WHERE l.source = sr.source AND l.external_id = sr.external_id)
                OR EXISTS (SELECT 1 FROM playlist_item i WHERE i.source = sr.source AND i.external_id = sr.external_id))
            SQL), 'the demo opens with key and BPM');
        self::assertGreaterThan(0, $this->connection()->fetchOne("SELECT count(*) FROM audio_features WHERE status = 'found'"));

        // The DJ's demo login: what the callback does (CallbackAuthenticator).
        $again = self::service(LogIn::class)(FakeIdentityProvider::codeOf(FakeIdentityProvider::TEST_DJ), 'verifier');
        self::service(CommandBus::class)->dispatch(new QueueLibraryRead($again->toString(), ReadTrigger::FirstLogin->value));

        self::assertSame($user, $again->toString(), 'the same account');
        self::assertSame(0, Worker::queued(self::getContainer()));
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM sync_run'));
    }

    /** Off fakes Test DJ is nobody's login: their code would go to the real source. */
    #[Test]
    public function it_refuses_on_another_source(): void
    {
        $output = new BufferedOutput();

        $code = new ReadForTestDjCommand(self::service(TestDjRead::class), self::service(SourceCalls::class), 'spotify')(new SymfonyStyle(new ArrayInput([]), $output));

        self::assertSame(1, $code);
        self::assertStringContainsString('Only on the fake source (FLOWKEY_SOURCE=fake), not on spotify: Test DJ is its login.', self::oneLine($output->fetch()));
        self::assertSame(0, $this->connection()->fetchOne('SELECT count(*) FROM source_account'));
    }

    /**
     * A read that does not end done (here: the read model says it failed; nothing on the queue this process watches)
     * fails the command, and says how it ended.
     */
    #[Test]
    public function it_fails_when_the_djs_read_does_not_end_done(): void
    {
        $failed = new LibraryReadView('failed', 3, 159, 159, false, '2026-12-20T12:00:00+00:00', 'source_error', null, null);
        $reads = new class($failed) implements LibraryReadQuery {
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
        $read = new TestDjRead(self::service(LogIn::class), self::service(CommandBus::class), $reads, self::service(AudioLookupRepository::class),
            self::service(Transaction::class), ['library_reads' => new InMemoryTransport()], $messenger, new NullLogger(), 1);
        $output = new BufferedOutput();

        $code = new ReadForTestDjCommand($read, self::service(SourceCalls::class), 'fake')(new SymfonyStyle(new ArrayInput([]), $output));

        self::assertSame(1, $code);
        self::assertStringContainsString('Test DJ\'s read is failed (source_error): the DJ reads their library at their login.', self::oneLine($output->fetch()));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function command(string $name): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester(new Application(self::$kernel)->find($name));
    }

    /** SymfonyStyle wraps long lines; the assertions read the message as one line. */
    private static function oneLine(string $display): string
    {
        return (string) preg_replace('/\s+/', ' ', $display);
    }
}
