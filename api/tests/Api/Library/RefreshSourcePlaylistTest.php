<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Application\Command\RefreshIndex;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Shared\Application\CommandBus;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/refresh-source-playlist (sync 2): the source playlist follows Spotify, but only when its snapshot id changed. */
final class RefreshSourcePlaylistTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('set', 'The set', true, 'snap-1', FakeSource::items(['t1', 't2', 't3']))],
            array_map(FakeSource::track(...), ['t1', 't2', 't3']),
        ));
        $this->service(CommandBus::class)->dispatch(new RefreshIndex());
    }

    #[Test]
    public function a_change_made_in_the_source_shows_after_the_refresh(): void
    {
        $this->changeBehindTheAppsBack('snap-2', ['t1', 't3']);

        $this->refresh($this->playlistId('The set'));

        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/playlists/'.$this->playlistId('The set'));
        $playlist = $this->json();
        self::assertSame('snap-2', $playlist['snapshotId']);
        self::assertSame(['t1', 't3'], array_column((array) $playlist['items'], 'title'));
    }

    #[Test]
    public function unchanged_snapshot_does_not_reload(): void
    {
        // The items differ but the snapshot id is the same: a reload would show them, so the index must still hold the old ones.
        $this->changeBehindTheAppsBack('snap-1', ['t3']);

        $this->refresh($this->playlistId('The set'));

        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/playlists/'.$this->playlistId('The set'));
        self::assertSame(['t1', 't2', 't3'], array_column((array) $this->json()['items'], 'title'));
    }

    #[Test]
    public function an_unknown_playlist_answers_404(): void
    {
        $this->refresh('019ab0c0-1111-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @param array<mixed> $body */
    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400(array $body): void
    {
        $this->client->jsonRequest('POST', '/api/commands/refresh-source-playlist', $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function malformedBodies(): iterable
    {
        yield 'no playlist id' => [[]];
        yield 'not an id' => [['playlistId' => 'nope']];
    }

    /** @param list<string> $tracks */
    private function changeBehindTheAppsBack(string $snapshot, array $tracks): void
    {
        $this->service(FakeSourceStore::class)->change(static fn (FakeSourceState $state): FakeSourceState => $state->withPlaylist(
            new FakePlaylist('set', 'The set', true, $snapshot, FakeSource::items($tracks)),
        ));
    }

    private function refresh(string $playlistId): void
    {
        $this->client->jsonRequest('POST', '/api/commands/refresh-source-playlist', ['playlistId' => $playlistId]);
    }
}
