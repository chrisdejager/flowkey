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
        self::assertNull($read->playlistsTotal());
        self::assertSame(0, $read->playlistsDone());
        self::assertFalse($read->likedSongsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:00Z'), $read->updatedAt());
    }

    #[Test]
    public function started_runs_it_and_a_second_start_keeps_it_running_from_the_first(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->started(new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertSame(ReadState::Running, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:01Z'), $read->startedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:05:00Z'), $read->updatedAt(), 'every step shows it is alive');
        self::assertFalse($read->isFinished());
    }

    #[Test]
    public function the_listing_sets_the_total_and_every_playlist_read_moves_the_count_and_the_time(): void
    {
        $read = self::running();
        $read->listed(3, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        self::assertSame(3, $read->playlistsTotal());
        self::assertSame(0, $read->playlistsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:02Z'), $read->updatedAt());

        $read->playlistsRead(2, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        self::assertSame(2, $read->playlistsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:03Z'), $read->updatedAt());
    }

    #[Test]
    public function the_count_never_goes_back_when_a_next_step_walks_the_read_playlists_again(): void
    {
        $read = self::running();
        $read->listed(3, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $read->playlistsRead(2, new \DateTimeImmutable('2026-12-15T10:00:03Z'));
        $read->listed(3, new \DateTimeImmutable('2026-12-15T10:01:02Z'));

        $read->playlistsRead(1, new \DateTimeImmutable('2026-12-15T10:01:03Z'));

        self::assertSame(2, $read->playlistsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:01:03Z'), $read->updatedAt());
    }

    #[Test]
    public function the_count_never_passes_the_total(): void
    {
        $read = self::running();
        $read->playlistsRead(1, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        self::assertSame(0, $read->playlistsDone(), 'nothing counts before the listing');
        $read->listed(3, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $read->playlistsRead(4, new \DateTimeImmutable('2026-12-15T10:00:03Z'));
        self::assertSame(3, $read->playlistsDone());

        $read->listed(2, new \DateTimeImmutable('2026-12-15T10:01:02Z'));

        self::assertSame(2, $read->playlistsTotal(), 'she deleted a playlist meanwhile');
        self::assertSame(2, $read->playlistsDone());
    }

    #[Test]
    public function liked_songs_read_is_kept_with_the_time(): void
    {
        $read = self::running();
        $read->likedSongsRead(new \DateTimeImmutable('2026-12-15T10:00:09Z'));

        self::assertTrue($read->likedSongsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:09Z'), $read->updatedAt());
    }

    #[Test]
    public function a_finished_read_takes_no_progress(): void
    {
        $read = self::queued();
        $read->failed('stalled', new \DateTimeImmutable('2026-12-15T10:20:00Z'));

        foreach ([
            static fn () => $read->listed(3, new \DateTimeImmutable('2026-12-15T10:21:00Z')),
            static fn () => $read->playlistsRead(1, new \DateTimeImmutable('2026-12-15T10:21:00Z')),
            static fn () => $read->likedSongsRead(new \DateTimeImmutable('2026-12-15T10:21:00Z')),
        ] as $progress) {
            try {
                $progress();
                self::fail('A finished read should refuse progress.');
            } catch (ReadFinished $refused) {
                self::assertSame(\sprintf('Library read %s is finished already.', self::ID), $refused->getMessage());
            }
        }
        self::assertSame(0, $read->playlistsDone());
        self::assertNull($read->playlistsTotal());
        self::assertFalse($read->likedSongsDone());
    }

    #[Test]
    public function a_read_that_has_not_moved_for_ten_minutes_has_stalled(): void
    {
        $read = self::running();
        $read->playlistsRead(0, new \DateTimeImmutable('2026-12-15T10:00:30Z'));

        self::assertFalse($read->hasStalled(new \DateTimeImmutable('2026-12-15T10:10:30Z')));
        self::assertTrue($read->hasStalled(new \DateTimeImmutable('2026-12-15T10:10:31Z')));
    }

    #[Test]
    public function a_queued_read_stalls_too_and_a_finished_one_never(): void
    {
        $queued = self::queued();
        self::assertTrue($queued->hasStalled(new \DateTimeImmutable('2026-12-15T10:10:01Z')));

        $queued->failed('source_error', new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        self::assertFalse($queued->hasStalled(new \DateTimeImmutable('2026-12-15T11:00:00Z')));
    }

    #[Test]
    public function done_finishes_it(): void
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));
        $read->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        self::assertSame(ReadState::Done, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:02:00Z'), $read->finishedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:02:00Z'), $read->updatedAt());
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
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:02:00Z'), $read->updatedAt());
        self::assertTrue($read->isFinished());
    }

    #[Test]
    public function only_a_read_failed_as_login_required_waits_for_her_login(): void
    {
        $stopped = self::running();
        $stopped->failed(LibraryRead::LOGIN_REQUIRED, new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $failed = self::running();
        $failed->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));
        $done = self::running();
        $done->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        self::assertSame('login_required', $stopped->error());
        self::assertTrue($stopped->waitsForLogin());
        self::assertFalse($failed->waitsForLogin());
        self::assertFalse($done->waitsForLogin());
        self::assertFalse(self::running()->waitsForLogin());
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
        $this->expectExceptionMessage(\sprintf('Library read %s is not running.', self::ID));

        self::queued()->done(new \DateTimeImmutable('2026-12-15T10:02:00Z'));
    }

    #[Test]
    public function a_running_read_waits_until_the_moment_the_source_named(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertSame(ReadState::Waiting, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T11:30:00Z'), $read->resumesAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:05:00Z'), $read->updatedAt());
        self::assertFalse($read->isFinished());
    }

    #[Test]
    public function a_step_after_the_wait_runs_it_again_from_its_first_start(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));
        $read->started(new \DateTimeImmutable('2026-12-15T11:30:01Z'));

        self::assertSame(ReadState::Running, $read->state());
        self::assertNull($read->resumesAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:01Z'), $read->startedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T11:30:01Z'), $read->updatedAt());
    }

    #[Test]
    public function a_read_resumes_nowhere_unless_it_waits(): void
    {
        self::assertNull(self::queued()->resumesAt());
        self::assertNull(self::running()->resumesAt());
    }

    #[Test]
    public function a_waiting_read_waits_still_until_the_moment_it_resumes(): void
    {
        $read = self::running();
        self::assertFalse($read->waitsStill(new \DateTimeImmutable('2026-12-15T10:05:00Z')), 'running');
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertTrue($read->waitsStill(new \DateTimeImmutable('2026-12-15T11:29:59Z')));
        self::assertFalse($read->waitsStill(new \DateTimeImmutable('2026-12-15T11:30:00Z')));
    }

    #[Test]
    public function a_waiting_read_stalls_only_ten_minutes_after_the_moment_it_resumes(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertFalse($read->hasStalled(new \DateTimeImmutable('2026-12-15T13:10:00Z')));
        self::assertTrue($read->hasStalled(new \DateTimeImmutable('2026-12-15T13:10:01Z')));
    }

    #[Test]
    public function a_waiting_read_taken_over_fails_and_resumes_nowhere(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));
        $read->failed('stalled', new \DateTimeImmutable('2026-12-15T13:10:01Z'));

        self::assertSame(ReadState::Failed, $read->state());
        self::assertNull($read->resumesAt());
        self::assertFalse($read->hasStalled(new \DateTimeImmutable('2026-12-15T14:00:00Z')));
    }

    #[Test]
    public function only_a_running_read_waits(): void
    {
        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is not running.', self::ID));

        self::queued()->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));
    }

    #[Test]
    public function a_finished_read_does_not_wait(): void
    {
        $read = self::running();
        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is finished already.', self::ID));
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));
    }

    #[Test]
    public function a_waiting_read_is_not_done_before_a_step_runs_it_again(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        $this->expectException(ReadFinished::class);
        $read->done(new \DateTimeImmutable('2026-12-15T10:06:00Z'));
    }

    private static function running(): LibraryRead
    {
        $read = self::queued();
        $read->started(new \DateTimeImmutable('2026-12-15T10:00:01Z'));

        return $read;
    }

    private static function queued(): LibraryRead
    {
        return LibraryRead::queued(LibraryReadId::fromString(self::ID), UserId::fromString(self::USER), ReadTrigger::FirstLogin,
            new \DateTimeImmutable('2026-12-15T10:00:00Z'));
    }
}
