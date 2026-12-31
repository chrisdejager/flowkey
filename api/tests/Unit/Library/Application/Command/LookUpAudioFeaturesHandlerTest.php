<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Command;

use App\Library\Application\Command\LookUpAudioFeatures;
use App\Library\Application\Command\LookUpAudioFeaturesHandler;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\AudioSourceUnavailable;
use App\Library\Application\Port\FoundFeatures;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureStore;
use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\AudioLookup\LookupWaitReason;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\RecordingId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Tests\Support\InlineTransaction;
use App\Tests\Support\InMemoryAudioFeatureStore;
use App\Tests\Support\InMemoryAudioLookups;
use App\Tests\Support\RecordingCommandBus;
use App\Tests\Support\ScriptedAudioFeatureProvider;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class LookUpAudioFeaturesHandlerTest extends TestCase
{
    private const string ONE = '019ab0c0-3333-7000-8000-000000000001';
    private const string TWO = '019ab0c0-3333-7000-8000-000000000002';

    private InMemoryAudioLookups $lookups;
    private RecordingCommandBus $bus;
    private InlineTransaction $transaction;
    private MockClock $clock;
    private TestHandler $log;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-29T10:00:00+00:00');
        $this->lookups = new InMemoryAudioLookups(AudioLookup::idle($this->clock->now()));
        $this->lookups->lookup->queue($this->clock->now());
        $this->bus = new RecordingCommandBus();
        $this->transaction = new InlineTransaction();
        $this->log = new TestHandler();
    }

    #[Test]
    public function a_batch_is_looked_up_and_stored_and_the_next_step_queued_in_one_transaction(): void
    {
        $store = self::store([self::lookup(self::ONE), self::lookup(self::TWO)]);
        $answer = new LookupAnswer([self::ONE => new FoundFeatures(CamelotKey::fromString('8A'), 'fake', new Bpm(112.0), 'fake')], [self::TWO => 'fake']);
        $provider = self::provider($answer);
        $this->clock->modify('+1 minute');
        $store->onSave = function (): bool {
            $this->clock->sleep(1.234);

            return $this->transaction->runs >= 2 && [] === $this->bus->sent;
        };

        $this->handler($store, $provider, batchSize: 7)(new LookUpAudioFeatures());

        self::assertSame([7], $store->limits);
        self::assertSame([[self::ONE, self::TWO]], $provider->asked);
        self::assertSame([[$answer, '2026-12-29 10:01']], $store->saved);
        self::assertEquals([[new LookUpAudioFeatures(), 0]], $this->bus->sent);
        self::assertSame([true], $store->onSaveSaid, 'stored, then the next step sent, in the second transaction');
        self::assertSame(2, $this->transaction->runs);
        self::assertSame(LookupState::Running, $this->lookups->lookup->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:01:00+00:00'), $this->lookups->lookup->updatedAt());
        self::assertSame(1, $this->lookups->saves);
        $step = $this->logged('audio_lookup.step');
        self::assertSame([['batch' => 2, 'found' => 1, 'not_found' => 1, 'ms' => 1234]], $step);
    }

    #[Test]
    public function a_step_takes_twenty_recordings_by_default(): void
    {
        $store = self::store([]);

        new LookUpAudioFeaturesHandler($this->lookups, $store, self::provider(new LookupAnswer([], [])), $this->bus, $this->transaction, $this->clock,
            new Logger('worker'))(new LookUpAudioFeatures());

        self::assertSame([20], $store->limits);
    }

    #[Test]
    public function with_nothing_missing_the_lookup_is_idle_again(): void
    {
        $provider = self::provider(new LookupAnswer([], []));
        $this->clock->modify('+1 minute');

        $this->handler(self::store([]), $provider)(new LookUpAudioFeatures());

        self::assertSame(LookupState::Idle, $this->lookups->lookup->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:01:00+00:00'), $this->lookups->lookup->updatedAt());
        self::assertSame(1, $this->lookups->saves);
        self::assertSame([], $provider->asked);
        self::assertSame([], $this->bus->sent);
        self::assertCount(1, $this->logged('audio_lookup.done'));
    }

    /** @return iterable<string, array{bool, LookupWaitReason, string}> */
    public static function stops(): iterable
    {
        yield 'busy' => [true, LookupWaitReason::SourceBusy, 'source_busy'];
        yield 'down' => [false, LookupWaitReason::SourceDown, 'source_down'];
    }

    #[Test]
    #[DataProvider('stops')]
    public function a_source_that_stops_keeps_what_was_answered_and_the_lookup_waits_with_its_next_step_queued_for_then(bool $busy, LookupWaitReason $reason, string $logged): void
    {
        $store = self::store([self::lookup(self::ONE), self::lookup(self::TWO)]);
        $answer = new LookupAnswer([self::ONE => new FoundFeatures(CamelotKey::fromString('8A'), 'deezer', null, null)], [],
            new AudioSourceUnavailable('deezer', $busy, new \DateTimeImmutable('2026-12-29T10:02:00.5+00:00')));
        $this->clock->modify('+1 minute');
        $this->clock->sleep(0.3);
        $inOneTransaction = [];
        $store->onSave = function () use (&$inOneTransaction): bool {
            $inOneTransaction[] = [$this->transaction->runs, $this->lookups->lookup->state(), $this->bus->sent];

            return true;
        };

        $this->handler($store, self::provider($answer))(new LookUpAudioFeatures());

        self::assertSame([[$answer, '2026-12-29 10:01']], $store->saved, 'what was answered so far is kept');
        self::assertEquals([[2, LookupState::Running, []]], $inOneTransaction);
        self::assertSame(2, $this->transaction->runs, 'stored, waiting and the next step sent in one transaction');
        $lookup = $this->lookups->lookup;
        self::assertSame(LookupState::Waiting, $lookup->state());
        self::assertSame($reason, $lookup->waitReason());
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:02:01+00:00'), $lookup->resumesAt());
        self::assertSame(2, $this->lookups->saves);
        self::assertEquals([[new LookUpAudioFeatures(), 61]], $this->bus->sent, 'one step, no sooner than it goes on: 60.7 s, in whole seconds');
        self::assertSame([['source' => 'deezer', 'reason' => $logged, 'resumes_at' => '2026-12-29T10:02:01+00:00']], $this->logged('audio_lookup.waiting'));
        self::assertTrue($this->log->hasWarning('audio_lookup.waiting'));
        self::assertSame([['batch' => 2, 'found' => 1, 'not_found' => 0, 'ms' => 0]], $this->logged('audio_lookup.step'));
    }

    #[Test]
    public function a_step_that_comes_before_the_lookup_goes_on_does_nothing(): void
    {
        $this->waiting('2026-12-29T10:05:00+00:00');
        $store = self::store([self::lookup(self::ONE)]);
        $provider = self::provider(new LookupAnswer([], []));
        $this->clock->modify('+4 minutes');

        $this->handler($store, $provider)(new LookUpAudioFeatures());

        self::assertSame(LookupState::Waiting, $this->lookups->lookup->state(), 'the delayed step is on its way');
        self::assertSame(0, $this->lookups->saves);
        self::assertSame([], $store->limits);
        self::assertSame([], $provider->asked);
        self::assertSame([], $this->bus->sent);
        self::assertSame([['resumes_at' => '2026-12-29T10:05:00+00:00']], $this->logged('audio_lookup.early_step'));
        self::assertSame([], $this->logged('audio_lookup.done'));
        self::assertSame([], $this->logged('audio_lookup.left_over_step'));
    }

    #[Test]
    public function the_step_queued_for_then_goes_on_with_the_lookup(): void
    {
        $this->waiting('2026-12-29T10:05:00+00:00');
        $provider = self::provider(new LookupAnswer([], [self::ONE => 'deezer']));
        $this->clock->modify('+5 minutes');

        $this->handler(self::store([self::lookup(self::ONE)]), $provider)(new LookUpAudioFeatures());

        self::assertSame([[self::ONE]], $provider->asked);
        self::assertSame(LookupState::Running, $this->lookups->lookup->state());
        self::assertNull($this->lookups->lookup->resumesAt());
        self::assertEquals([[new LookUpAudioFeatures(), 0]], $this->bus->sent);
    }

    #[Test]
    public function without_a_provider_nothing_is_asked_and_the_lookup_is_idle(): void
    {
        $store = self::store([self::lookup(self::ONE)]);

        $this->handler($store, null)(new LookUpAudioFeatures());

        self::assertSame([], $store->limits);
        self::assertSame(LookupState::Idle, $this->lookups->lookup->state());
        self::assertSame([], $this->bus->sent);
    }

    #[Test]
    public function a_step_left_over_while_the_lookup_is_idle_does_nothing(): void
    {
        $this->lookups->lookup->done($this->clock->now());
        $store = self::store([self::lookup(self::ONE)]);
        $provider = self::provider(new LookupAnswer([], []));

        $this->handler($store, $provider)(new LookUpAudioFeatures());

        self::assertSame([], $store->limits);
        self::assertSame([], $provider->asked);
        self::assertSame(0, $this->lookups->saves);
        self::assertSame([], $this->bus->sent);
        self::assertCount(1, $this->logged('audio_lookup.left_over_step'));
    }

    #[Test]
    public function when_the_provider_fails_the_lookup_is_idle_again_and_the_error_goes_on(): void
    {
        $store = self::store([self::lookup(self::ONE)]);
        $provider = self::provider(new \RuntimeException('down'));
        $this->clock->modify('+1 minute');

        try {
            $this->handler($store, $provider)(new LookUpAudioFeatures());
            self::fail('the error goes on');
        } catch (\RuntimeException $error) {
            self::assertSame('down', $error->getMessage());
        }

        self::assertSame(LookupState::Idle, $this->lookups->lookup->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:01:00+00:00'), $this->lookups->lookup->updatedAt());
        self::assertSame(2, $this->lookups->saves, 'running, then idle again');
        self::assertSame([], $store->saved);
        self::assertSame([], $this->bus->sent);
        self::assertSame([], $this->logged('audio_lookup.step'));
    }

    #[Test]
    public function when_finding_the_next_batch_fails_the_lookup_is_idle_again_and_the_error_goes_on(): void
    {
        $store = new InMemoryAudioFeatureStore([], new \RuntimeException('connection lost'));
        $provider = self::provider(new LookupAnswer([], []));
        $this->clock->modify('+1 minute');

        try {
            $this->handler($store, $provider)(new LookUpAudioFeatures());
            self::fail('the error goes on');
        } catch (\RuntimeException $error) {
            self::assertSame('connection lost', $error->getMessage());
        }

        self::assertSame(LookupState::Idle, $this->lookups->lookup->state(), 'the next read queues it again');
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:01:00+00:00'), $this->lookups->lookup->updatedAt());
        self::assertSame(1, $this->lookups->saves);
        self::assertSame([], $provider->asked);
        self::assertSame([], $this->bus->sent);
    }

    private function waiting(string $resumesAt): void
    {
        $this->lookups->lookup->waitUntil(new \DateTimeImmutable($resumesAt), LookupWaitReason::SourceBusy, $this->clock->now());
    }

    private function handler(AudioFeatureStore $store, ?AudioFeatureProvider $provider, int $batchSize = 20): LookUpAudioFeaturesHandler
    {
        return new LookUpAudioFeaturesHandler($this->lookups, $store, $provider, $this->bus, $this->transaction, $this->clock,
            new Logger('worker', [$this->log]), $batchSize);
    }

    /** @return list<array<array-key, mixed>> the context of every line with this message */
    private function logged(string $message): array
    {
        return array_values(array_map(static fn ($record): array => $record->context,
            array_filter($this->log->getRecords(), static fn ($record): bool => $message === $record->message)));
    }

    /** @param list<RecordingLookup> $missing */
    private static function store(array $missing): InMemoryAudioFeatureStore
    {
        return new InMemoryAudioFeatureStore($missing);
    }

    private static function provider(LookupAnswer|\Throwable $answer): ScriptedAudioFeatureProvider
    {
        return new ScriptedAudioFeatureProvider($answer);
    }

    private static function lookup(string $id): RecordingLookup
    {
        return new RecordingLookup(RecordingId::fromString($id), new TrackReference(Source::Fake, 'copper'), null, 'Copper', ['Ilse Dun'], 200_000);
    }
}
