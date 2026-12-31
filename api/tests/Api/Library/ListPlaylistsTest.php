<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * GET /api/playlists: the playlists of the logged-in user, as indexed from the source by a library read, a page at a
 * time: `{ items, total }`, in the DJ's library's order (the source's listing), searched on the name with `q`.
 */
final class ListPlaylistsTest extends ApiTestCase
{
    #[Test]
    public function lists_the_indexed_playlists_in_the_djs_library_s_order_with_track_count_and_editable(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState([
            new FakePlaylist('stilte_2026', 'Stilte 2026', true, 'snap-1', FakeSource::items(['t1', 't2', 't3'])),
            new FakePlaylist('afterglow', 'afterglow favourites', false, 'snap-2', FakeSource::items(['t4'])),
            new FakePlaylist('flowing_2025', 'Flowing 2025', true, 'snap-3', []),
            new FakePlaylist('with_intro', 'With intro', true, 'snap-4', [FakeItem::localFile('Intro.mp3'), new FakeItem('t1')]),
        ], array_map(FakeSource::track(...), ['t1', 't2', 't3', 't4'])));
        $this->readLibrary();

        $this->client->request('GET', '/api/playlists');

        self::assertResponseIsSuccessful();
        self::assertSame(4, $this->json()['total']);
        $playlists = $this->json()['items'];
        self::assertIsArray($playlists);
        self::assertSame(
            [
                ['name' => 'Stilte 2026', 'trackCount' => 3, 'editable' => true],
                ['name' => 'afterglow favourites', 'trackCount' => 1, 'editable' => false],
                ['name' => 'Flowing 2025', 'trackCount' => 0, 'editable' => true],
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
        self::assertSame(['items' => [], 'total' => 0], $this->json());
    }

    #[Test]
    public function twenty_at_a_time_by_default_and_the_next_from_an_offset(): void
    {
        $this->givenPlaylists(23);

        $this->client->request('GET', '/api/playlists');
        self::assertSame(23, $this->json()['total']);
        self::assertSame(array_map(self::setName(...), range(23, 4, -1)), $this->names());

        $this->client->request('GET', '/api/playlists?offset=20&limit=20');
        self::assertSame(23, $this->json()['total']);
        self::assertSame(['Set 03', 'Set 02', 'Set 01'], $this->names());

        $this->client->request('GET', '/api/playlists?offset=1&limit=2');
        self::assertSame(['Set 22', 'Set 21'], $this->names());
    }

    #[Test]
    public function a_search_on_the_name_ignoring_case_counts_its_hits(): void
    {
        $this->givenPlaylists(23);

        $this->client->request('GET', '/api/playlists?q=set%202&offset=1&limit=3');

        self::assertResponseIsSuccessful();
        self::assertSame(4, $this->json()['total']);
        self::assertSame(['Set 22', 'Set 21', 'Set 20'], $this->names());
    }

    #[Test]
    public function the_playlists_asked_by_id_in_that_order(): void
    {
        $this->givenPlaylists(3);
        $first = $this->playlistId('Set 01');
        $third = $this->playlistId('Set 03');

        $this->client->request('GET', '/api/playlists?ids='.$third.',019ab0c0-1111-7000-8000-000000000009,'.$first);

        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->json()['total']);
        self::assertSame(['Set 03', 'Set 01'], $this->names());
    }

    /** @return iterable<string, array{string}> */
    public static function badQueries(): iterable
    {
        yield 'offset below 0' => ['?offset=-1'];
        yield 'offset no number' => ['?offset=x'];
        yield 'limit 0' => ['?limit=0'];
        yield 'limit over 100' => ['?limit=101'];
        yield 'limit no number' => ['?limit=twenty'];
        yield 'id that is no id' => ['?ids=stilte'];
        yield 'empty ids' => ['?ids='];
        yield 'trailing comma' => ['?ids=019ab0c0-1111-7000-8000-000000000001,'];
        yield 'search that is no UTF-8' => ['?q=%FF'];
        yield 'search with a NUL byte' => ['?q=sti%00lte'];
        yield 'more than 20 ids' => ['?ids='.implode(',', array_fill(0, 21, '019ab0c0-1111-7000-8000-000000000001'))];
    }

    #[Test]
    #[DataProvider('badQueries')]
    public function a_bad_query_answers_400_invalid_query(string $query): void
    {
        $this->client->request('GET', '/api/playlists'.$query);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_query', $this->json()['error']);
    }

    private function givenPlaylists(int $count): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(array_map(
            static fn (int $n): FakePlaylist => new FakePlaylist('set_'.$n, self::setName($n), true, 'snap-'.$n, []),
            range($count, 1, -1),
        ), []));
        $this->readLibrary();
    }

    private static function setName(int $n): string
    {
        return \sprintf('Set %02d', $n);
    }

    /** @return list<mixed> */
    private function names(): array
    {
        $items = $this->json()['items'];
        self::assertIsArray($items);

        return array_column($items, 'name');
    }
}
