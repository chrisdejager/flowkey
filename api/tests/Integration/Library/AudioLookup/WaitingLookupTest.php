<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\AudioLookup;

use App\Library\Application\Command\LookUpAudioFeatures;
use App\Library\Application\Command\LookUpAudioFeaturesHandler;
use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Infrastructure\Dbal\DbalAudioFeatureStore;
use App\Library\Infrastructure\Doctrine\DoctrineAudioLookupRepository;
use App\Shared\Application\CommandBus;
use App\Shared\Infrastructure\DbalTransaction;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\NoSpotifyInTests;
use App\Tests\Support\ScriptedAudioFeatureProvider;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Messenger\Worker;

/**
 * A lookup that waits, on the worker's real queue: the Doctrine transport (every other test has it in memory), the
 * container's own handler and Deezer source, with Deezer's answers scripted.
 */
final class WaitingLookupTest extends DatabaseTestCase
{
    private const string FIRST = '019ab0c0-3333-7000-8000-000000000001';
    private const string SECOND = '019ab0c0-3333-7000-8000-000000000002';
    private const string NO_DATA = '{"error": {"type": "DataException", "message": "no data", "code": 800}}';
    private const string NO_HITS = '{"data": [], "total": 0}';

    /** @var array<string, mixed> the settings of the test environment, back after the test */
    private array $settings = [];

    protected function setUp(): void
    {
        $main = ['MESSENGER_TRANSPORT_DSN' => 'doctrine://default', 'FLOWKEY_SOURCE' => 'spotify', 'FLOWKEY_AUDIO_SOURCES' => 'deezer_preview'];
        $this->settings = array_intersect_key($_ENV, $main);
        $_ENV = $main + $_ENV;
        parent::setUp();
        foreach ([self::FIRST => 'NLA000000001', self::SECOND => 'NLA000000002'] as $id => $isrc) {
            $this->connection()->insert('recording', ['id' => $id, 'title' => 'Title', 'artists' => '{Kay}', 'duration_ms' => 1, 'isrc' => $isrc]);
            $this->connection()->insert('source_reference', ['source' => 'spotify', 'external_id' => $isrc, 'recording_id' => $id]);
            $this->connection()->insert('liked_song', ['user_id' => TestUser::ID, 'source' => 'spotify', 'external_id' => $isrc]);
        }
    }

    protected function tearDown(): void
    {
        $_ENV = $this->settings + $_ENV;
        parent::tearDown();
    }

    #[Test]
    public function a_busy_deezer_makes_the_lookup_wait_in_the_queue_and_it_goes_on_by_itself(): void
    {
        // By ISRC, then by artist and title; the second recording's search is refused and later asked again from the start.
        $this->deezerAnswers(new MockResponse(self::NO_DATA), new MockResponse(self::NO_HITS),
            new MockResponse(self::NO_DATA), new MockResponse('', ['http_code' => 429, 'response_headers' => ['retry-after' => '3600']]),
            new MockResponse(self::NO_DATA), new MockResponse(self::NO_HITS));
        $queue = self::getContainer()->get(AudioLookupQueue::class);
        self::assertInstanceOf(AudioLookupQueue::class, $queue);
        $queue->queue();
        $before = time();

        $this->work();

        self::assertSame([[self::FIRST, 'not_found']], $this->statuses(), 'what was answered so far is kept, the refused one is not marked');
        self::assertSame(['waiting', 'source_busy'], $this->connection()->fetchNumeric('SELECT state, wait_reason FROM audio_lookup'));
        self::assertEqualsWithDelta($before + 3601, $this->number('SELECT extract(epoch FROM resumes_at)::int FROM audio_lookup'), 5);
        self::assertSame(1, $this->number('SELECT count(*) FROM messenger_messages'), 'the next step is on its way');
        self::assertContains($this->number(<<<'SQL'
            SELECT extract(epoch FROM (m.available_at AT TIME ZONE 'UTC') - l.resumes_at)::int FROM messenger_messages m, audio_lookup l
            SQL), [0, 1, 2], 'never before the lookup goes on: the step would come early and end, with no other on its way');

        $this->work();
        self::assertSame(1, $this->number('SELECT count(*) FROM messenger_messages'), 'the worker leaves the step until then');

        $this->connection()->executeStatement("UPDATE audio_lookup SET resumes_at = resumes_at - interval '3605 seconds'");
        $this->connection()->executeStatement("UPDATE messenger_messages SET available_at = available_at - interval '3605 seconds'");
        $this->work();

        self::assertSame([[self::FIRST, 'not_found'], [self::SECOND, 'not_found']], $this->statuses());
        self::assertSame(['idle', null], $this->connection()->fetchNumeric('SELECT state, wait_reason FROM audio_lookup'));
        self::assertSame(0, $this->number('SELECT count(*) FROM messenger_messages'));
    }

    #[Test]
    public function a_wait_whose_step_cannot_be_queued_is_not_kept(): void
    {
        $this->connection()->executeStatement("UPDATE audio_lookup SET state = 'queued'");
        $bus = new class implements CommandBus {
            public function dispatch(object $command): void
            {
                throw new \LogicException('It waits.');
            }

            public function dispatchAfter(object $command, int $seconds): void
            {
                throw new \RuntimeException('The queue is gone.');
            }
        };
        $provider = new ScriptedAudioFeatureProvider(new LookupAnswer([], [self::FIRST => 'deezer'], new AudioSourceUnavailable('deezer', true, new \DateTimeImmutable('+1 hour'))));
        $handler = new LookUpAudioFeaturesHandler(new DoctrineAudioLookupRepository($this->entityManager()), new DbalAudioFeatureStore($this->connection()),
            $provider, $bus, new DbalTransaction($this->connection()), new NativeClock(), new NullLogger());

        try {
            $handler(new LookUpAudioFeatures());
            self::fail('the error goes on');
        } catch (\RuntimeException $failed) {
            self::assertSame('The queue is gone.', $failed->getMessage());
        }

        self::assertSame([], $this->statuses());
        self::assertSame(['idle', null], $this->connection()->fetchNumeric('SELECT state, resumes_at FROM audio_lookup'), 'not waiting for a step that never comes: the next read queues it');
    }

    private function deezerAnswers(MockResponse ...$answers): void
    {
        self::getContainer()->set(NoSpotifyInTests::class, static function (string $method, string $url) use (&$answers): MockResponse {
            self::assertStringStartsWith('https://api.deezer.com/', $url);

            return array_shift($answers) ?? throw new \LogicException('Deezer was asked once too often.');
        });
    }

    /** The worker container on the lookup's queue, until nothing is due there. */
    private function work(): void
    {
        $transport = self::getContainer()->get('messenger.transport.audio_lookups');
        self::assertInstanceOf(TransportInterface::class, $transport);
        $bus = self::getContainer()->get('command.bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $events = new EventDispatcher();
        $events->addListener(WorkerRunningEvent::class, static function (WorkerRunningEvent $event): void {
            if ($event->isWorkerIdle()) {
                $event->getWorker()->stop();
            }
        });
        new Worker(['audio_lookups' => $transport], $bus, $events)->run();
    }

    /** @return list<list<mixed>> */
    private function statuses(): array
    {
        return $this->connection()->fetchAllNumeric('SELECT recording_id, status FROM audio_features ORDER BY 1');
    }

    private function number(string $sql): int
    {
        $number = $this->connection()->fetchOne($sql);
        self::assertIsInt($number);

        return $number;
    }
}
