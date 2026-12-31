<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Application\Lookup;

use App\Library\Application\Command\LookUpAudioFeatures;
use App\Library\Application\Lookup\AudioLookupQueue;
use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\AudioLookup\LookupWaitReason;
use App\Tests\Support\InlineTransaction;
use App\Tests\Support\InMemoryAudioLookups;
use App\Tests\Support\RecordingCommandBus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class AudioLookupQueueTest extends TestCase
{
    #[Test]
    public function an_idle_lookup_is_queued_and_its_first_step_sent_once(): void
    {
        $clock = new MockClock('2026-12-29T10:00:00+00:00');
        $lookups = new InMemoryAudioLookups(AudioLookup::idle($clock->now()));
        $bus = new RecordingCommandBus();
        $transaction = new InlineTransaction();
        $queue = new AudioLookupQueue($lookups, self::createStub(AudioFeatureProvider::class), $bus, $transaction, $clock);
        $clock->modify('+1 minute');

        $queue->queue();
        self::assertCount(1, $bus->sent);
        $queue->queue();

        self::assertSame(LookupState::Queued, $lookups->lookup->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-29T10:01:00+00:00'), $lookups->lookup->updatedAt());
        self::assertSame(1, $lookups->saves);
        self::assertEquals([[new LookUpAudioFeatures(), 0]], $bus->sent);
        self::assertSame(2, $transaction->runs);
    }

    #[Test]
    public function a_waiting_lookup_is_left_alone_as_its_next_step_is_on_its_way(): void
    {
        $clock = new MockClock('2026-12-29T10:00:00+00:00');
        $lookup = AudioLookup::idle($clock->now());
        $lookup->queue($clock->now());
        $lookup->waitUntil($clock->now()->modify('+1 minute'), LookupWaitReason::SourceBusy, $clock->now());
        $lookups = new InMemoryAudioLookups($lookup);
        $bus = new RecordingCommandBus();

        new AudioLookupQueue($lookups, self::createStub(AudioFeatureProvider::class), $bus, new InlineTransaction(), $clock)->queue();

        self::assertSame(LookupState::Waiting, $lookup->state());
        self::assertSame(0, $lookups->saves);
        self::assertSame([], $bus->sent);
    }

    #[Test]
    public function without_a_provider_nothing_is_queued(): void
    {
        $clock = new MockClock();
        $lookups = new InMemoryAudioLookups(AudioLookup::idle($clock->now()));
        $bus = new RecordingCommandBus();
        $transaction = new InlineTransaction();

        new AudioLookupQueue($lookups, null, $bus, $transaction, $clock)->queue();

        self::assertSame(LookupState::Idle, $lookups->lookup->state());
        self::assertSame([], $bus->sent);
        self::assertSame(0, $transaction->runs);
    }
}
