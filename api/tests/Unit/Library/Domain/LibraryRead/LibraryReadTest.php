<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Domain\LibraryRead;

use App\Library\Domain\LibraryRead\LibraryRead;
use App\Library\Domain\LibraryRead\LibraryReadId;
use App\Library\Domain\LibraryRead\ReadFinished;
use App\Library\Domain\LibraryRead\ReadState;
use App\Library\Domain\LibraryRead\ReadTrigger;
use App\Library\Domain\LibraryRead\WaitReason;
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
    public function a_new_read_lists_from_the_first_playlist(): void
    {
        $read = self::queued();

        self::assertSame([0, 0, false], [$read->listingOffset(), $read->playlistsListed(), $read->listingWhole()]);
    }

    #[Test]
    public function every_page_listed_moves_the_offset_the_count_listed_and_the_time(): void
    {
        $read = self::running();

        $read->listedPage(50, 50, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $read->listedPage(49, 100, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        self::assertSame([100, 99, false], [$read->listingOffset(), $read->playlistsListed(), $read->listingWhole()]);
        self::assertNull($read->playlistsTotal(), 'not known before the listing is whole');
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:03Z'), $read->updatedAt());
    }

    #[Test]
    public function the_last_page_makes_the_listing_whole_and_sets_the_total(): void
    {
        $read = self::running();
        $read->listedPage(50, 50, new \DateTimeImmutable('2026-12-15T10:00:02Z'));

        $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        self::assertTrue($read->listingWhole());
        self::assertSame(53, $read->playlistsTotal());
        self::assertSame([50, 53], [$read->listingOffset(), $read->playlistsListed()]);
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:03Z'), $read->updatedAt());
    }

    #[Test]
    public function an_empty_library_is_listed_whole_with_its_first_page(): void
    {
        $read = self::running();

        $read->listedPage(0, null, new \DateTimeImmutable('2026-12-15T10:00:02Z'));

        self::assertSame([true, 0], [$read->listingWhole(), $read->playlistsTotal()]);
    }

    #[Test]
    public function a_whole_listing_takes_no_more_pages(): void
    {
        $read = self::running();
        $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:02Z'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(\sprintf('The listing of library read %s is whole already.', self::ID));
        $read->listedPage(1, null, new \DateTimeImmutable('2026-12-15T10:00:03Z'));
    }

    #[Test]
    public function every_playlist_read_moves_the_count_and_the_time(): void
    {
        $read = self::running();
        $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:02Z'));

        $read->playlistsRead(2, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        self::assertSame(2, $read->playlistsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:03Z'), $read->updatedAt());
    }

    #[Test]
    public function the_count_never_goes_back(): void
    {
        // A step handed out again after its worker died reads on from where the read had got: it reports no lower count.
        $read = self::running();
        $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        $read->playlistsRead(2, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        $read->playlistsRead(1, new \DateTimeImmutable('2026-12-15T10:01:03Z'));

        self::assertSame(2, $read->playlistsDone());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:01:03Z'), $read->updatedAt());
    }

    #[Test]
    public function the_count_never_passes_the_total(): void
    {
        $read = self::running();
        $read->playlistsRead(1, new \DateTimeImmutable('2026-12-15T10:00:02Z'));
        self::assertSame(0, $read->playlistsDone(), 'nothing counts before the listing is whole');
        $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:00:02Z'));

        $read->playlistsRead(4, new \DateTimeImmutable('2026-12-15T10:00:03Z'));

        self::assertSame(3, $read->playlistsDone());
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
            static fn () => $read->listedPage(3, null, new \DateTimeImmutable('2026-12-15T10:21:00Z')),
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
        self::assertSame(0, $read->playlistsListed());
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
    public function only_a_read_failed_as_login_required_waits_for_the_djs_login(): void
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
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), WaitReason::Budget, new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertSame(ReadState::Waiting, $read->state());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T11:30:00Z'), $read->resumesAt());
        self::assertSame(WaitReason::Budget, $read->waitReason());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:05:00Z'), $read->updatedAt());
        self::assertFalse($read->isFinished());
    }

    #[Test]
    public function a_step_after_the_wait_runs_it_again_from_its_first_start(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));
        $read->started(new \DateTimeImmutable('2026-12-15T11:30:01Z'));

        self::assertSame(ReadState::Running, $read->state());
        self::assertNull($read->resumesAt());
        self::assertNull($read->waitReason());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T10:00:01Z'), $read->startedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-15T11:30:01Z'), $read->updatedAt());
    }

    #[Test]
    public function a_read_resumes_nowhere_unless_it_waits(): void
    {
        self::assertNull(self::queued()->resumesAt());
        self::assertNull(self::running()->resumesAt());
        self::assertNull(self::running()->waitReason());
    }

    #[Test]
    public function a_waiting_read_waits_still_until_the_moment_it_resumes(): void
    {
        $read = self::running();
        self::assertFalse($read->waitsStill(new \DateTimeImmutable('2026-12-15T10:05:00Z')), 'running');
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T11:30:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertTrue($read->waitsStill(new \DateTimeImmutable('2026-12-15T11:29:59Z')));
        self::assertFalse($read->waitsStill(new \DateTimeImmutable('2026-12-15T11:30:00Z')));
    }

    #[Test]
    public function a_waiting_read_stalls_only_ten_minutes_after_the_moment_it_resumes(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));

        self::assertFalse($read->hasStalled(new \DateTimeImmutable('2026-12-15T13:10:00Z')));
        self::assertTrue($read->hasStalled(new \DateTimeImmutable('2026-12-15T13:10:01Z')));
    }

    #[Test]
    public function a_waiting_read_taken_over_fails_and_resumes_nowhere(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));
        $read->failed('stalled', new \DateTimeImmutable('2026-12-15T13:10:01Z'));

        self::assertSame(ReadState::Failed, $read->state());
        self::assertNull($read->resumesAt());
        self::assertNull($read->waitReason());
        self::assertFalse($read->hasStalled(new \DateTimeImmutable('2026-12-15T14:00:00Z')));
    }

    #[Test]
    public function only_a_running_read_waits(): void
    {
        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is not running.', self::ID));

        self::queued()->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));
    }

    #[Test]
    public function a_finished_read_does_not_wait(): void
    {
        $read = self::running();
        $read->failed('source_error', new \DateTimeImmutable('2026-12-15T10:02:00Z'));

        $this->expectException(ReadFinished::class);
        $this->expectExceptionMessage(\sprintf('Library read %s is finished already.', self::ID));
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));
    }

    #[Test]
    public function a_waiting_read_is_not_done_before_a_step_runs_it_again(): void
    {
        $read = self::running();
        $read->waitUntil(new \DateTimeImmutable('2026-12-15T13:00:00Z'), WaitReason::SourceBusy, new \DateTimeImmutable('2026-12-15T10:05:00Z'));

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
