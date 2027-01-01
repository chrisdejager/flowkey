<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\Worker;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;

/**
 * POST /api/commands/refresh-index (queues a library read), GET /api/sync (where it is) and GET /api/index (the
 * sidebar's status).
 */
final class RefreshIndexTest extends ApiTestCase
{
    #[Test]
    public function an_empty_index_has_no_tracks(): void
    {
        $this->client->request('GET', '/api/index');

        self::assertResponseIsSuccessful();
        self::assertSame(['tracks' => 0, 'withKeyAndBpm' => 0, 'lookup' => ['state' => 'idle', 'resumesAt' => null]], $this->json());
    }

    #[Test]
    public function before_any_read_there_is_no_library_read(): void
    {
        $this->client->request('GET', '/api/sync');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['error']);
    }

    #[Test]
    public function refresh_queues_a_read_that_the_worker_does_and_the_status_counts_the_tracks_with_key_and_bpm(): void
    {
        $this->client->disableReboot();
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('set', 'The set', true, 'snap-1', FakeSource::items(['t1', 't2']))],
            [FakeSource::track('t1'), FakeSource::track('t2', key: null, bpm: null), FakeSource::track('t3')],
            FakeSource::items(['t3', 't1']),
        ));

        $this->client->jsonRequest('POST', '/api/commands/refresh-index');
        self::assertResponseStatusCodeSame(204);
        // Checked in the database: the next request would reset the in-memory transport that holds the read.
        $connection = $this->service(Connection::class);
        self::assertSame(['queued'], $connection->fetchFirstColumn('SELECT state FROM sync_run'), 'answered before the read');
        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM playlist'));

        self::assertSame(1, Worker::run(static::getContainer()));
        $this->client->request('GET', '/api/sync');
        $read = $this->json();
        self::assertSame('done', $read['state']);
        self::assertSame([1, 1, true], [$read['playlistsDone'], $read['playlistsTotal'], $read['likedSongs']]);
        self::assertIsString($read['finishedAt']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $read['finishedAt']);
        $this->client->request('GET', '/api/index');
        self::assertSame(['tracks' => 3, 'withKeyAndBpm' => 2, 'lookup' => ['state' => 'idle', 'resumesAt' => null]], $this->json(), 't1 is in both places and counts once; t2 has no key');
    }

    #[Test]
    public function a_second_refresh_while_one_is_queued_queues_nothing(): void
    {
        $this->client->disableReboot();

        $this->client->jsonRequest('POST', '/api/commands/refresh-index');
        $this->client->request('GET', '/api/sync');
        self::assertSame(['state' => 'queued', 'playlistsDone' => 0, 'playlistsTotal' => null, 'playlistsListed' => 0, 'likedSongs' => false, 'finishedAt' => null,
            'error' => null, 'resumesAt' => null, 'waitReason' => null], $this->json());
        $this->client->jsonRequest('POST', '/api/commands/refresh-index');

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, Worker::queued(static::getContainer()), 'the second request sent no message');
        self::assertSame(1, $this->service(Connection::class)->fetchOne('SELECT count(*) FROM sync_run'));
    }
}
