<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\Test;

/**
 * GET /api/playlists: the playlists of the logged-in user, as indexed from the source by a library read.
 */
final class ListPlaylistsTest extends ApiTestCase
{
    #[Test]
    public function lists_the_indexed_playlists_by_name_with_track_count_and_editable(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState([
            new FakePlaylist('stilte_2026', 'Stilte 2026', true, 'snap-1', FakeSource::items(['t1', 't2', 't3'])),
            new FakePlaylist('afterglow', 'afterglow favourites', false, 'snap-2', FakeSource::items(['t4'])),
            new FakePlaylist('flowing_2025', 'Flowing 2025', true, 'snap-3', []),
            new FakePlaylist('with_intro', 'With intro', true, 'snap-4', [new FakeItem('Intro.mp3', localFile: true), new FakeItem('t1')]),
        ], array_map(FakeSource::track(...), ['t1', 't2', 't3', 't4'])));
        $this->readLibrary();

        $this->client->request('GET', '/api/playlists');

        self::assertResponseIsSuccessful();
        $playlists = $this->json();
        self::assertSame(
            [
                ['name' => 'afterglow favourites', 'trackCount' => 1, 'editable' => false],
                ['name' => 'Flowing 2025', 'trackCount' => 0, 'editable' => true],
                ['name' => 'Stilte 2026', 'trackCount' => 3, 'editable' => true],
                ['name' => 'With intro', 'trackCount' => 2, 'editable' => false],
            ],
            array_map(static fn (mixed $playlist): array => array_diff_key((array) $playlist, ['id' => true]), $playlists),
        );
        foreach ($playlists as $playlist) {
            self::assertIsArray($playlist);
            self::assertIsString($playlist['id']);
            self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/', $playlist['id']);
        }
    }

    #[Test]
    public function an_empty_index_lists_nothing(): void
    {
        $this->client->request('GET', '/api/playlists');

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json());
    }
}
