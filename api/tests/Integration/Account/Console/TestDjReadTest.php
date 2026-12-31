<?php

declare(strict_types=1);

namespace App\Tests\Integration\Account\Console;

use App\Account\Application\LogIn;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Account\UI\Console\TestDjRead;
use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadRepository;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use App\Shared\Application\Transaction;
use App\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;

/** The read for Test DJ after the seed (its whole run: ReadForTestDjCommandTest); here the read it cannot finish. */
final class TestDjReadTest extends DatabaseTestCase
{
    /**
     * A read of the DJ's already on its way, whose step this process does not hold (the worker container has it, or it
     * died): it waits no longer than its time limit, and hands back the read as it is.
     */
    #[Test]
    public function it_gives_up_at_its_time_limit_on_a_read_it_cannot_take(): void
    {
        $container = self::getContainer();
        $logIn = $container->get(LogIn::class);
        $reads = $container->get(LibraryReadRepository::class);
        self::assertInstanceOf(LogIn::class, $logIn);
        self::assertInstanceOf(LibraryReadRepository::class, $reads);
        $user = $logIn(FakeIdentityProvider::codeOf(FakeIdentityProvider::TEST_DJ), 'verifier');
        $reads->add(LibraryRead::queued($reads->nextId(), $user, ReadTrigger::FirstLogin, new \DateTimeImmutable()));

        $bus = $container->get(CommandBus::class);
        $query = $container->get(LibraryReadQuery::class);
        $queue = $container->get('messenger.transport.library_reads');
        $messenger = $container->get('command.bus');
        self::assertInstanceOf(CommandBus::class, $bus);
        self::assertInstanceOf(LibraryReadQuery::class, $query);
        self::assertInstanceOf(ReceiverInterface::class, $queue);
        self::assertInstanceOf(MessageBusInterface::class, $messenger);
        $started = microtime(true);

        $lookups = $container->get(AudioLookupRepository::class);
        $transaction = $container->get(Transaction::class);
        self::assertInstanceOf(AudioLookupRepository::class, $lookups);
        self::assertInstanceOf(Transaction::class, $transaction);

        $read = new TestDjRead($logIn, $bus, $query, $lookups, $transaction, ['library_reads' => $queue], $messenger, new NullLogger(), 1)();

        self::assertSame('queued', $read->state);
        self::assertLessThan(5, microtime(true) - $started);
    }
}
