<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\LibraryRead;

use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\ReadFinished;
use App\Library\Domain\LibraryRead\ReadState;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LibraryReadTest extends TestCase
{
    private const string ID = '019ab0c0-4444-7000-8000-000000000001';
    private const string USER = '019ab0c0-1111-7000-8000-000000000001';

    #[Test]
    public function a_queued_read_knows_its_user_trigger_and_time(): void
    {
        $read = self::queued();

        self::assertSame(self::ID, $read->id()->toString());
        self::assertSame(self::USER, $read->userId()->toString());
        self::assertSame(ReadTrigger::FirstLogin, $read->trigger());
        self::assertSame(ReadState::Queued, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:00Z'), $read->queuedAt());
        self::assertNull($read->startedAt());
        self::assertNull($read->finishedAt());
        self::assertNull($read->error());
        self::assertFalse($read->isFinished());
    }

    #[Test]
    public function started_runs_it_and_a_second_start_keeps_it_running_from_the_first(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->started(new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertSame(ReadState::Running, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:01Z'), $read->startedAt());
        self::assertFalse($read->isFinished());
    }

    #[Test]
    public function done_finishes_it(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        self::assertSame(ReadState::Done, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:02:00Z'), $read->finishedAt());
        self::assertNull($read->error());
        self::assertTrue($read->isFinished());
    }

    #[Test]
    public function failed_finishes_it_with_a_code(): void
    {
        $read = self::queued();
        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        self::assertSame(ReadState::Failed, $read->state());
        self::assertSame('source_error', $read->error());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:02:00Z'), $read->finishedAt());
        self::assertTrue($read->isFinished());
    }

    #[Test]
    public function a_finished_read_refuses_to_start_again(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is finished already.', self::ID));
        $read->started(new \DateTimeImmutable('2026-12-15T10:03:00Z'));
    }

    #[Test]
    public function a_finished_read_cannot_finish_again(): void
    {
        $read = self::queued();
        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        $this->expectException(ReadFinished::class);
        $read->failed('login_required', new \DateTimeImmutable('2026-12-15T10:03:00Z'));
    }

    #[Test]
    public function a_failed_read_is_not_done_later(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is finished already.', self::ID));
        $read->done(new \DateTimeImmutable('2026-12-15T10:03:00Z'));
    }

    #[Test]
    public function only_a_running_read_is_done(): void
    {
        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s has not started.', self::ID));

        self::queued()->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));
    }

    private static function queued(): LibraryRead
    {
        return LibraryRead::queued(LibraryReadId::fromString(self::ID), UserId::fromString(self::USER), ReadTrigger::FirstLogin,
            new \DateTimeImmutable('2026-12-15T10:00:00Z'));
    }
}
