<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/refresh-index (sync 1) and GET /api/index (the header's status). */
final class RefreshIndexTest extends ApiTestCase
{
    #[Test]
    public function an_empty_index_has_no_tracks(): void
    {
        $this->client->request('GET', '/api/index');

        self::assertResponseIsSuccessful();
        self::assertSame(['tracks' => 0, 'withKeyAndBpm' => 0], $this->json());
    }

    #[Test]
    public function refresh_indexes_the_source_and_the_status_counts_the_tracks_with_key_and_bpm(): void
    {
        $this->client->disableReboot();
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('set', 'The set', true, 'snap-1', FakeSource::items(['t1', 't2']))],
            [FakeSource::track('t1'), FakeSource::track('t2', key: null, bpm: null), FakeSource::track('t3')],
            FakeSource::items(['t3', 't1']),
        ));

        $this->client->jsonRequest('POST', '/api/commands/refresh-index');
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/index');

        self::assertSame(['tracks' => 3, 'withKeyAndBpm' => 2], $this->json(), 't1 is in both places and counts once; t2 has no key');
    }
}
