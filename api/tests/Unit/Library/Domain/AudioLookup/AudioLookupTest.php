<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\AudioLookup;

use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\LookupState;
use App\Library\Domain\AudioLookup\LookupWaitReason;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AudioLookupTest extends TestCase
{
    #[Test]
    public function it_is_queued_only_from_idle(): void
    {
        $lookup = AudioLookup::idle(self::at('10:00'));

        self::assertTrue($lookup->queue(self::at('10:01')));
        self::assertSame(LookupState::Queued, $lookup->state());
        self::assertFalse($lookup->queue(self::at('10:02')), 'queued already');

        $lookup->started(self::at('10:03'));
        self::assertFalse($lookup->queue(self::at('10:04')), 'running');
        self::assertSame(LookupState::Running, $lookup->state());
        self::assertEquals(self::at('10:03'), $lookup->updatedAt(), 'a refused queue changes nothing');
    }

    #[Test]
    public function a_step_starts_it_from_queued_and_the_next_step_keeps_it_running(): void
    {
        $lookup = AudioLookup::idle(self::at('10:00'));
        $lookup->queue(self::at('10:01'));

        $lookup->started(self::at('10:02'));
        $lookup->started(self::at('10:03'));

        self::assertSame(LookupState::Running, $lookup->state());
        self::assertEquals(self::at('10:03'), $lookup->updatedAt());
    }

    #[Test]
    public function an_idle_lookup_has_no_step_to_start(): void
    {
        $this->expectException(\LogicException::class);

        AudioLookup::idle(self::at('10:00'))->started(self::at('10:01'));
    }

    #[Test]
    public function done_goes_back_to_idle_and_can_be_queued_again(): void
    {
        $lookup = AudioLookup::idle(self::at('10:00'));
        $lookup->queue(self::at('10:01'));
        $lookup->started(self::at('10:02'));

        $lookup->done(self::at('10:05'));

        self::assertSame(LookupState::Idle, $lookup->state());
        self::assertEquals(self::at('10:05'), $lookup->updatedAt());
        self::assertTrue($lookup->queue(self::at('10:06')));
        self::assertEquals(self::at('10:06'), $lookup->updatedAt());
    }

    #[Test]
    public function a_running_lookup_waits_with_its_moment_and_reason_until_a_step_from_that_moment_on(): void
    {
        $lookup = self::running();
        self::assertNull($lookup->resumesAt());
        self::assertNull($lookup->waitReason());
        self::assertFalse($lookup->waitsStill(self::at('10:02')), 'it does not wait');

        $lookup->waitUntil(self::at('10:30'), LookupWaitReason::SourceBusy, self::at('10:03'));

        self::assertSame(LookupState::Waiting, $lookup->state());
        self::assertEquals(self::at('10:30'), $lookup->resumesAt());
        self::assertSame(LookupWaitReason::SourceBusy, $lookup->waitReason());
        self::assertEquals(self::at('10:03'), $lookup->updatedAt());
        self::assertFalse($lookup->queue(self::at('10:04')), 'its next step is on its way');
        self::assertTrue($lookup->waitsStill(self::at('10:29')));
        self::assertFalse($lookup->waitsStill(self::at('10:30')));

        $lookup->started(self::at('10:30'));

        self::assertSame(LookupState::Running, $lookup->state());
        self::assertNull($lookup->resumesAt());
        self::assertNull($lookup->waitReason());
        self::assertFalse($lookup->waitsStill(self::at('10:29')));
    }

    #[Test]
    public function a_waiting_lookup_is_not_started_before_its_moment(): void
    {
        $lookup = self::running();
        $lookup->waitUntil(self::at('10:30'), LookupWaitReason::SourceDown, self::at('10:03'));

        try {
            $lookup->started(self::at('10:29'));
            self::fail('It waits still.');
        } catch (\LogicException $refused) {
            self::assertStringContainsString('2026-12-29T10:30:00+00:00', $refused->getMessage());
        }
        self::assertSame(LookupState::Waiting, $lookup->state());
    }

    #[Test]
    public function the_moment_it_goes_on_is_a_whole_second_never_earlier_than_asked(): void
    {
        $lookup = self::running();

        $lookup->waitUntil(new \DateTimeImmutable('2026-12-29T10:30:00.000001+02:00'), LookupWaitReason::SourceBusy, self::at('10:03'));
        self::assertSame('2026-12-29T10:30:01.000000+02:00', $lookup->resumesAt()->format('Y-m-d\TH:i:s.uP'), 'as the database keeps it');

        $lookup->waitUntil(new \DateTimeImmutable('2026-12-29T10:30:05+02:00'), LookupWaitReason::SourceBusy, self::at('10:03'));
        self::assertSame('2026-12-29T10:30:05.000000+02:00', $lookup->resumesAt()->format('Y-m-d\TH:i:s.uP'), 'a second chain of steps can make it wait again');
    }

    #[Test]
    public function an_idle_lookup_has_nothing_to_wait_for(): void
    {
        $this->expectException(\LogicException::class);

        AudioLookup::idle(self::at('10:00'))->waitUntil(self::at('10:30'), LookupWaitReason::SourceBusy, self::at('10:01'));
    }

    #[Test]
    public function a_waiting_lookup_that_is_done_waits_no_longer(): void
    {
        $lookup = self::running();
        $lookup->waitUntil(self::at('10:30'), LookupWaitReason::SourceBusy, self::at('10:03'));

        $lookup->done(self::at('10:31'));

        self::assertSame(LookupState::Idle, $lookup->state());
        self::assertNull($lookup->resumesAt());
        self::assertNull($lookup->waitReason());
    }

    #[Test]
    public function a_lookup_that_has_not_moved_for_ten_minutes_has_stalled_and_is_queued_anew(): void
    {
        $queued = AudioLookup::idle(self::at('10:00'));
        $queued->queue(self::at('10:01'));
        self::assertFalse($queued->queue(self::at('10:11')), 'ten minutes: not yet');
        self::assertTrue($queued->queue(self::at('10:11')->modify('+1 second')));
        self::assertFalse($queued->queue(self::at('10:12')), 'queued just now');

        $running = self::running();
        self::assertTrue($running->queue(self::at('10:13')));
        self::assertSame(LookupState::Queued, $running->state());
    }

    #[Test]
    public function a_waiting_lookup_stalls_only_ten_minutes_after_the_moment_it_was_to_go_on(): void
    {
        $lookup = self::running();
        $lookup->waitUntil(self::at('10:30'), LookupWaitReason::SourceBusy, self::at('10:03'));

        self::assertFalse($lookup->queue(self::at('10:40')));
        self::assertTrue($lookup->queue(self::at('10:41')));
        self::assertSame(LookupState::Queued, $lookup->state());
        self::assertNull($lookup->resumesAt());
    }

    private static function running(): AudioLookup
    {
        $lookup = AudioLookup::idle(self::at('10:00'));
        $lookup->queue(self::at('10:01'));
        $lookup->started(self::at('10:02'));

        return $lookup;
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-29T'.$time.':00+00:00');
    }
}
