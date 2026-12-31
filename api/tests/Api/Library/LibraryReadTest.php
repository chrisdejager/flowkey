<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/sync: the DJ's latest library read, with its progress, which the reading screen and "Refresh" show. */
final class LibraryReadTest extends ApiTestCase
{
    #[Test]
    public function a_read_on_its_way_shows_the_playlists_read_of_all_and_whether_the_djs_liked_songs_are_read(): void
    {
        $this->givenARead("'running', 1503, 1503, 612, false, now(), null, null");

        $this->client->request('GET', '/api/sync');

        self::assertResponseIsSuccessful();
        self::assertSame(['state' => 'running', 'playlistsDone' => 612, 'playlistsTotal' => 1503, 'playlistsListed' => 1503, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null, 'resumesAt' => null, 'waitReason' => null], $this->json());
    }

    #[Test]
    public function before_the_first_step_listed_the_djs_playlists_the_total_is_not_known(): void
    {
        $this->givenARead("'queued', null, 0, 0, false, now(), null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'queued', 'playlistsDone' => 0, 'playlistsTotal' => null, 'playlistsListed' => 0, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null, 'resumesAt' => null, 'waitReason' => null], $this->json());
    }

    #[Test]
    public function while_it_lists_the_djs_playlists_it_shows_how_many_are_listed_so_far(): void
    {
        $this->givenARead("'running', null, 2350, 0, false, now(), null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'running', 'playlistsDone' => 0, 'playlistsTotal' => null, 'playlistsListed' => 2350, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null, 'resumesAt' => null, 'waitReason' => null], $this->json());
    }

    #[Test]
    public function a_read_that_has_not_moved_for_ten_minutes_shows_as_failed_so_the_dj_can_try_again(): void
    {
        // The next request takes it over (QueueLibraryRead); until then the screens offer "Try again".
        $this->givenARead("'running', 3, 3, 1, false, date_trunc('second', now()) - interval '601 seconds', null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'failed', 'playlistsDone' => 1, 'playlistsTotal' => 3, 'playlistsListed' => 3, 'likedSongs' => false,
            'finishedAt' => null, 'error' => 'stalled', 'resumesAt' => null, 'waitReason' => null], $this->json());
    }

    #[Test]
    public function a_read_still_moving_within_ten_minutes_shows_as_it_is(): void
    {
        $this->givenARead("'queued', null, 0, 0, false, now() - interval '590 seconds', null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['queued', null], [$this->json()['state'], $this->json()['error']]);
    }

    #[Test]
    public function a_finished_read_shows_as_it_ended(): void
    {
        $this->givenARead("'failed', 3, 3, 2, false, '2026-12-16T10:00:00Z', '2026-12-16T10:00:00Z', 'source_busy'");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'failed', 'playlistsDone' => 2, 'playlistsTotal' => 3, 'playlistsListed' => 3, 'likedSongs' => false,
            'finishedAt' => '2026-12-16T10:00:00Z', 'error' => 'source_busy', 'resumesAt' => null, 'waitReason' => null], $this->json());
    }

    #[Test]
    public function a_waiting_read_shows_when_it_goes_on(): void
    {
        // Long after it last moved: the reads' budget has room again at 09:30 that day.
        $this->givenARead("'waiting', 3, 3, 1, false, now() - interval '3 hours', null, null", "'2099-01-01T09:30:00.000Z'", "'budget'");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'waiting', 'playlistsDone' => 1, 'playlistsTotal' => 3, 'playlistsListed' => 3, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null, 'resumesAt' => '2099-01-01T09:30:00Z', 'waitReason' => 'budget'], $this->json());
    }

    #[Test]
    public function a_waiting_read_not_gone_on_ten_minutes_after_its_moment_shows_as_failed(): void
    {
        $this->givenARead("'waiting', 3, 3, 1, false, now() - interval '3 hours', null, null", "date_trunc('second', now()) - interval '601 seconds'", "'source_busy'");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['failed', 'stalled', null, null], [$this->json()['state'], $this->json()['error'], $this->json()['resumesAt'], $this->json()['waitReason']]);
    }

    #[Test]
    public function a_waiting_read_within_ten_minutes_of_its_moment_still_waits(): void
    {
        $this->givenARead("'waiting', 3, 3, 1, false, now() - interval '3 hours', null, null", "now() - interval '590 seconds'", "'source_busy'");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['waiting', null, 'source_busy'], [$this->json()['state'], $this->json()['error'], $this->json()['waitReason']]);
    }

    /**
     * @param string $values    state, playlists_total, playlists_listed, playlists_done, liked_songs_done, updated_at, finished_at, error
     * @param string $resumesAt  resumes_at, only for a waiting read
     * @param string $waitReason wait_reason, only for a waiting read
     */
    private function givenARead(string $values, string $resumesAt = 'null', string $waitReason = 'null'): void
    {
        $this->service(Connection::class)->executeStatement(<<<SQL
            INSERT INTO sync_run (id, user_id, trigger, queued_at, state, playlists_total, playlists_listed, playlists_done, liked_songs_done, updated_at, finished_at, error, resumes_at, wait_reason)
            VALUES ('019ab0c0-4444-7000-8000-000000000001', :user, 'first_login', now() - interval '4 hours', {$values}, {$resumesAt}, {$waitReason})
            SQL, ['user' => TestUser::ID]);
    }
}
