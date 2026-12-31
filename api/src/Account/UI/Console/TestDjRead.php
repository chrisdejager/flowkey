<?php

declare(strict_types=1);

namespace App\Account\UI\Console;

use App\Account\Application\LogIn;
use App\Account\Infrastructure\Fake\FakeIdentityProvider;
use App\Library\Application\Command\QueueLibraryRead;
use App\Library\Application\Query\LibraryReadQuery;
use App\Library\Application\Query\LibraryReadView;
use App\Library\Domain\AudioLookup\AudioLookupRepository;
use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Application\CommandBus;
use App\Shared\Application\Transaction;
use App\Shared\Domain\UserId;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\EventListener\StopWorkerOnTimeLimitListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Worker;

/**
 * The step right after the seed on the fake source (ReadForTestDjCommand): Test DJ's library is read before she logs
 * in, so the demo login lands in a library that is ready. Account's UI, as the callback is: only UI layers compose the
 * contexts (the login, then Library's QueueLibraryRead). Nothing of it is a second way of reading: she logs in as the
 * callback logs her in (LogIn with the fake code), her first read is queued as the callback queues it
 * (QueueLibraryRead, first_login), and its steps are handled by ReadLibraryHandler, taken from the library_reads queue
 * by Messenger's own Worker, as `messenger:consume` takes them, only in this process and in the foreground; so are the
 * steps of the key/BPM lookup the read queues (audio_lookups, LookUpAudioFeaturesHandler), so the demo opens with key
 * and BPM. In the
 * php container (make fixtures, a preview's first start) the fake source is not paced (FAKE_SOURCE_CALL_INTERVAL_MS
 * 0), so it takes seconds; the demo's nightly reset runs it in the worker container (ResetDemoHandler), at the
 * worker's pace, which is 0 too unless the server's shared .env sets it (about 165 calls: 1000 ms would pass the time
 * limit, docs/deploy.md, *The demo*). The worker container may take a step meanwhile (it shares the queues); this one
 * then waits until the read is finished (GET /api/sync's view of it, the sidebar's) and the lookup is idle, at most
 * $timeLimitSeconds. The run is recorded as any read is, so the sidebar
 * says the library is ready and her demo login, a known account with a finished read, queues nothing
 * (QueueLibraryReadHandler::readAtLogin).
 */
final readonly class TestDjRead
{
    /**
     * @param array<string, ReceiverInterface> $queues           library_reads, then audio_lookups (services.yaml)
     * @param int                              $timeLimitSeconds how long it waits at most for a read or lookup still on its way
     */
    public function __construct(
        private LogIn $logIn,
        private CommandBus $bus,
        private LibraryReadQuery $reads,
        private AudioLookupRepository $lookups,
        private Transaction $transaction,
        private array $queues,
        private MessageBusInterface $messenger,
        private LoggerInterface $logger,
        private int $timeLimitSeconds,
    ) {
    }

    /** @return LibraryReadView her read: done, unless it failed or is still on its way at the time limit */
    public function __invoke(): LibraryReadView
    {
        $user = ($this->logIn)(FakeIdentityProvider::codeOf(FakeIdentityProvider::TEST_DJ), '');
        $this->bus->dispatch(new QueueLibraryRead($user->toString(), ReadTrigger::FirstLogin->value));

        $events = new EventDispatcher();
        $events->addSubscriber(new StopWorkerOnTimeLimitListener($this->timeLimitSeconds, $this->logger));
        $events->addListener(WorkerRunningEvent::class, function (WorkerRunningEvent $event) use ($user): void {
            if (null !== $this->latest($user)->finishedAt && $this->lookupIdle()) {
                $event->getWorker()->stop();
            }
        });
        new Worker($this->queues, $this->messenger, $events, $this->logger)->run();

        return $this->latest($user);
    }

    /** Read anew under its lock, as the worker container may move it on too. */
    private function lookupIdle(): bool
    {
        return $this->transaction->run(fn (): bool => LookupState::Idle === $this->lookups->get()->state());
    }

    /** The read model, not the entity: the worker container may have moved the read on behind this process's back. */
    private function latest(UserId $user): LibraryReadView
    {
        return $this->reads->latest($user) ?? throw new \LogicException('Test DJ has no library read.');
    }
}
