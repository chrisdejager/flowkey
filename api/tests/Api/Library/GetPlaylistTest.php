<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/playlists/{id}: the source playlist with every item. */
final class GetPlaylistTest extends ApiTestCase
{
    #[Test]
    public function answers_the_playlist_with_its_items_in_order(): void
    {
        $this->givenTheSample();
        $id = $this->playlistId('Perjantaitanssit 21.11.2026');

        $this->client->request('GET', '/api/playlists/'.$id);

        self::assertResponseIsSuccessful();
        $playlist = $this->json();
        self::assertSame(['id' => $id, 'name' => 'Perjantaitanssit 21.11.2026', 'editable' => true, 'holdsOtherEntries' => false, 'itemsKnown' => true],
            array_intersect_key($playlist, ['id' => 0, 'name' => 0, 'editable' => 0, 'holdsOtherEntries' => 0, 'itemsKnown' => 0]));
        self::assertIsString($playlist['snapshotId']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $playlist['snapshotId']);
        self::assertIsArray($playlist['items']);
        self::assertCount(7, $playlist['items']);
        self::assertSame(
            ['position' => 5, 'sourcePosition' => 5, 'recordingId' => $this->recordingId('Copper Wire'), 'title' => 'Copper Wire', 'artists' => ['Nordvik Collective'], 'key' => '8A',
                'bpm' => 112.11, 'bpmFactor' => 1, 'keyBpmStatus' => 'found', 'foundYear' => 2023, 'durationMs' => 218000, 'source' => 'fake', 'reference' => 'KcoOA5EFSjtqYbKw7wKboX', 'labels' => []],
            $playlist['items'][5],
        );
        self::assertSame(range(0, 6), array_column($playlist['items'], 'position'));
        self::assertSame([], $playlist['otherEntries']);
    }

    #[Test]
    public function a_track_says_whether_its_key_and_bpm_were_looked_up(): void
    {
        $this->givenTheSample();
        $id = $this->playlistId('Perjantaitanssit 21.11.2026');
        $this->client->request('GET', '/api/playlists/'.$id);
        $recordings = array_column((array) $this->json()['items'], 'recordingId');
        $connection = $this->service(Connection::class);
        $connection->delete('audio_features', ['recording_id' => $recordings[0]]);
        $connection->executeStatement("UPDATE audio_features SET status = 'not_found', camelot_key = NULL, bpm = NULL WHERE recording_id = :id",
            ['id' => $recordings[1]]);

        $this->client->request('GET', '/api/playlists/'.$id);

        $items = (array) $this->json()['items'];
        self::assertSame(['pending', 'not_found', 'found'], \array_slice(array_column($items, 'keyBpmStatus'), 0, 3));
        self::assertSame([null, null], \array_slice(array_column($items, 'bpm'), 0, 2));
    }

    #[Test]
    public function a_followed_playlist_whose_tracks_the_source_keeps_closed_says_so(): void
    {
        $id = '019ab0c0-1111-7000-8000-0000000000aa';
        $this->service(Connection::class)->insert('playlist', ['id' => $id, 'user_id' => TestUser::ID, 'source' => 'fake', 'external_id' => 'closed',
            'name' => 'Followed mix', 'snapshot_id' => 's1', 'editable' => 'false', 'items_known' => 'false', 'track_count' => 40]);

        $this->client->request('GET', '/api/playlists/'.$id);

        self::assertResponseIsSuccessful();
        self::assertSame(['editable' => false, 'itemsKnown' => false, 'items' => []], array_intersect_key($this->json(), ['editable' => 0, 'itemsKnown' => 0, 'items' => 0]));
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function playlistsWithALocalFile(): iterable
    {
        yield 'theirs: the local file is why it is not editable' => [true, true];
        // A followed playlist is read-only anyway; the local file is not the reason.
        yield 'followed' => [false, false];
    }

    #[Test]
    #[DataProvider('playlistsWithALocalFile')]
    public function a_playlist_with_a_local_file_shows_its_tracks_and_is_not_editable(bool $own, bool $holdsOtherEntries): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('with_intro', 'With intro', $own, 's1', [FakeItem::localFile('Intro.mp3'), new FakeItem('t1')])],
            [FakeSource::track('t1', title: 'Warm Field')],
        ));
        $this->readLibrary();

        $this->client->request('GET', '/api/playlists/'.$this->playlistId('With intro'));

        self::assertResponseIsSuccessful();
        $playlist = $this->json();
        self::assertSame(['editable' => false, 'holdsOtherEntries' => $holdsOtherEntries], array_intersect_key($playlist, ['editable' => 0, 'holdsOtherEntries' => 0]));
        self::assertSame([[0, 1, 'Warm Field']], array_map(static fn (mixed $item): array => \is_array($item) ? [$item['position'], $item['sourcePosition'], $item['title']] : [],
            (array) $playlist['items']));
        self::assertSame([['sourcePosition' => 0, 'kind' => 'local_file', 'name' => 'Intro.mp3', 'by' => null]], $playlist['otherEntries']);
    }

    #[Test]
    public function other_entries_show_at_their_own_positions_and_the_tracks_keep_spotify_s(): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState(
            [new FakePlaylist('mixed', 'Mixed', true, 's1', [new FakeItem('t1'), FakeItem::episode('Breathwork 12', 'The Slow Show'),
                FakeItem::localFile('Drum Circle', 'Someone'), new FakeItem('t2'), FakeItem::unavailable()])],
            [FakeSource::track('t1', title: 'Warm Field'), FakeSource::track('t2', title: 'Copper Wire')],
        ));
        $this->readLibrary();

        $this->client->request('GET', '/api/playlists/'.$this->playlistId('Mixed'));

        $playlist = $this->json();
        self::assertSame([[0, 0, 'Warm Field'], [1, 3, 'Copper Wire']], array_map(
            static fn (mixed $item): array => \is_array($item) ? [$item['position'], $item['sourcePosition'], $item['title']] : [], (array) $playlist['items']));
        self::assertSame([
            ['sourcePosition' => 1, 'kind' => 'episode', 'name' => 'Breathwork 12', 'by' => 'The Slow Show'],
            ['sourcePosition' => 2, 'kind' => 'local_file', 'name' => 'Drum Circle', 'by' => 'Someone'],
            ['sourcePosition' => 4, 'kind' => 'unavailable', 'name' => null, 'by' => null],
        ], $playlist['otherEntries']);
    }

    #[Test]
    public function a_track_without_added_at_here_shows_the_year_it_was_found_elsewhere(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', '/api/playlists/'.$this->playlistId('Flowing 2026'));

        $items = $this->json()['items'];
        self::assertIsArray($items);
        $moss = array_values(array_filter($items, static fn (mixed $item): bool => \is_array($item) && 'Moss & Ember' === $item['title']));
        self::assertCount(1, $moss);
        self::assertSame(['key' => '8A', 'bpm' => 103.11, 'foundYear' => 2026], array_intersect_key($moss[0], ['key' => 0, 'bpm' => 0, 'foundYear' => 0]),
            'found in Lyrisch 2026, though Flowing 2026 has no Added At for it');
    }

    #[Test]
    public function items_show_the_labels_of_every_playlist_that_feeds_a_label(): void
    {
        $this->givenTheSample();
        $this->client->disableReboot();
        $this->createLabel('019ab0c0-2222-7000-8000-000000000001', 'Flowing', ['Flowing 2025', 'Flowing 2026']);
        $this->createLabel('019ab0c0-2222-7000-8000-000000000002', 'Staccato', ['Staccato 2025']);

        $this->client->request('GET', '/api/playlists/'.$this->playlistId('Perjantaitanssit 21.11.2026'));

        $items = $this->json()['items'];
        self::assertIsArray($items);
        self::assertSame(
            ['Ochre Morning' => [], 'Slow River Drum' => ['Flowing'], 'Warm Field' => ['Flowing'], 'Lantern Steps' => [], 'Glass Feathers' => ['Flowing', 'Staccato'],
                'Copper Wire' => ['Staccato'], 'Kinetic Bloom' => []],
            array_column($items, 'labels', 'title'),
            'Lantern Steps is only in Flowing 2023, Kinetic Bloom only in Staccato 2026: neither is linked',
        );
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->client->request('GET', '/api/playlists/019ab0c0-1111-7000-8000-000000000001');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    #[Test]
    public function an_id_that_is_no_uuid_answers_404(): void
    {
        $this->client->request('GET', '/api/playlists/flowing_2025');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('not_found', $this->json()['error']);
    }

    /** @param list<string> $playlists */
    private function createLabel(string $id, string $name, array $playlists): void
    {
        $this->client->request('POST', '/api/commands/create-label', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['labelId' => $id, 'name' => $name], \JSON_THROW_ON_ERROR));
        foreach ($playlists as $playlist) {
            $this->client->request('POST', '/api/commands/link-label-playlist', server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode(['labelId' => $id, 'playlistId' => $this->playlistId($playlist)], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(204);
        }
    }
}
