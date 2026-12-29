<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\AudioLookup;

use App\Library\Domain\AudioLookup\AudioLookup;
use App\Library\Domain\AudioLookup\LookupState;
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

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-29T'.$time.':00+00:00');
    }
}
