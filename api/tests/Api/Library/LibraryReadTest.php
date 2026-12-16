<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/sync: her latest library read, with its progress, which the reading screen and "Refresh" show. */
final class LibraryReadTest extends ApiTestCase
{
    #[Test]
    public function a_read_on_its_way_shows_the_playlists_read_of_all_and_whether_her_liked_songs_are_read(): void
    {
        $this->givenARead("'running', 1503, 612, false, now(), null, null");

        $this->client->request('GET', '/api/sync');

        self::assertResponseIsSuccessful();
        self::assertSame(['state' => 'running', 'playlistsDone' => 612, 'playlistsTotal' => 1503, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null], $this->json());
    }

    #[Test]
    public function before_the_first_step_listed_her_playlists_the_total_is_not_known(): void
    {
        $this->givenARead("'queued', null, 0, false, now(), null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'queued', 'playlistsDone' => 0, 'playlistsTotal' => null, 'likedSongs' => false,
            'finishedAt' => null, 'error' => null], $this->json());
    }

    #[Test]
    public function a_read_that_has_not_moved_for_ten_minutes_shows_as_failed_so_she_can_try_again(): void
    {
        // The next request takes it over (QueueLibraryRead); until then the screens offer "Try again".
        $this->givenARead("'running', 3, 1, false, date_trunc('second', now()) - interval '601 seconds', null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'failed', 'playlistsDone' => 1, 'playlistsTotal' => 3, 'likedSongs' => false,
            'finishedAt' => null, 'error' => 'stalled'], $this->json());
    }

    #[Test]
    public function a_read_still_moving_within_ten_minutes_shows_as_it_is(): void
    {
        $this->givenARead("'queued', null, 0, false, now() - interval '590 seconds', null, null");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['queued', null], [$this->json()['state'], $this->json()['error']]);
    }

    #[Test]
    public function a_finished_read_shows_as_it_ended(): void
    {
        $this->givenARead("'failed', 3, 2, false, '2026-12-16T10:00:00Z', '2026-12-16T10:00:00Z', 'source_busy'");

        $this->client->request('GET', '/api/sync');

        self::assertSame(['state' => 'failed', 'playlistsDone' => 2, 'playlistsTotal' => 3, 'likedSongs' => false,
            'finishedAt' => '2026-12-16T10:00:00Z', 'error' => 'source_busy'], $this->json());
    }

    /** @param string $values state, playlists_total, playlists_done, liked_songs_done, updated_at, finished_at, error */
    private function givenARead(string $values): void
    {
        $this->service(Connection::class)->executeStatement(<<<SQL
            INSERT INTO sync_run (id, user_id, trigger, queued_at, state, playlists_total, playlists_done, liked_songs_done, updated_at, finished_at, error)
            VALUES ('019ab0c0-4444-7000-8000-000000000001', :user, 'first_login', now() - interval '1 hour', {$values})
            SQL, ['user' => TestUser::ID]);
    }
}
