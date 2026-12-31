<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Tests\Api\ApiTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\TestUser;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/playlists/{id}/library-tracks?q=: her whole library by title and artist, whatever the key and BPM (US12). */
final class LibraryTracksTest extends ApiTestCase
{
    private const string OTHER_USER = '019ab0c0-0000-7000-8000-00000000000b';

    #[Test]
    public function a_found_track_looks_like_a_suggestion_and_says_whether_it_is_in_the_playlist(): void
    {
        $this->givenTheSample();
        $this->client->disableReboot();
        $this->command('create-label', ['labelId' => '019ab0c0-2222-7000-8000-000000000001', 'name' => 'Flowing']);
        $this->command('link-label-playlist', ['labelId' => '019ab0c0-2222-7000-8000-000000000001', 'playlistId' => $this->playlistId('Flowing 2026')]);
        $this->command('correct-bpm', ['recordingId' => $this->recordingId('Red Clay Dance'), 'factor' => 0.5]);

        $this->search('red clay', 'Perjantaitanssit 21.11.2026');

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->json()['total']);
        $found = $this->tracks()[0];
        self::assertIsArray($found);
        self::assertSame(
            ['recordingId', 'title', 'artists', 'key', 'bpm', 'bpmFactor', 'foundYear', 'releaseYear', 'durationMs', 'source', 'reference', 'labels', 'inPlaylist'],
            array_keys($found),
        );
        self::assertSame($this->recordingId('Red Clay Dance'), $found['recordingId']);
        self::assertSame(54.48, $found['bpm'], 'corrected');
        self::assertSame(0.5, $found['bpmFactor']);
        self::assertSame(2023, $found['foundYear']);
        self::assertSame(2008, $found['releaseYear']);
        self::assertSame('fake', $found['source']);
        self::assertSame(['Flowing'], $found['labels']);
        self::assertFalse($found['inPlaylist']);

        $this->search('copper wire', 'Perjantaitanssit 21.11.2026');
        self::assertSame([true], array_column($this->tracks(), 'inPlaylist'));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function searches(): iterable
    {
        yield 'a part of the title' => ['nder', ['Paper Thunder']];
        yield 'an artist' => ['nomad', ['Track P']];
        yield 'words from both, in any order, ignoring case' => ['  CHOIR  track nomad ', ['Track P']];
        yield 'each word must occur' => ['nomad thunder', []];
        yield 'any of its artists' => ['lune', ['Paper Thunder']];
        yield 'letters outside ASCII ignore case too' => ['ÄÄNI', ['Yön ääni']];
        yield 'a percent sign is text' => ['100%', ['100% Pure']];
        yield 'an underscore is text' => ['a_b', ['a_b']];
        yield 'a percent sign alone' => ['%', ['100% Pure']];
        yield 'a backslash is text' => ['\\', []];
    }

    /** @param list<string> $titles */
    #[Test]
    #[DataProvider('searches')]
    public function every_word_occurs_literally_in_title_or_artists(string $query, array $titles): void
    {
        $this->givenLiked([
            FakeSource::track('p', '3B', 90.0, title: 'Track P', artist: 'Nomad Choir'),
            new FakeTrack('t', 'Paper Thunder', ['Mika Holm', 'Lune'], 200000, null, '2024', '8A', 110.0),
            FakeSource::track('y', title: 'Yön ääni', artist: 'Kaski'),
            FakeSource::track('100', title: '100% Pure', artist: 'Kaski'),
            FakeSource::track('a_b', artist: 'Kaski'),
            FakeSource::track('axb', artist: 'Kaski'),
        ]);

        $this->search($query);

        self::assertResponseIsSuccessful();
        self::assertSame($titles, $this->titles());
        self::assertSame(\count($titles), $this->json()['total']);
    }

    #[Test]
    public function without_a_query_her_newest_finds_first_and_a_track_added_at_no_known_time_last(): void
    {
        $this->given(
            [new FakePlaylist('set', 'Set', true, 's1', []), new FakePlaylist('old', 'Old', false, 's2', FakeSource::items([['classic', '2019-05-01T00:00:00+00:00'], ['undated', null]]))],
            [FakeSource::track('classic'), FakeSource::track('new'), FakeSource::track('undated'), FakeSource::track('b'), FakeSource::track('a')],
            [new FakeItem('classic', '2026-10-01T00:00:00+00:00'), new FakeItem('new', '2026-09-01T00:00:00+00:00'),
                new FakeItem('b', '2026-08-01T00:00:00+00:00'), new FakeItem('a', '2026-08-01T00:00:00+00:00')],
        );

        foreach (['', '?q=', '?q=%20%20'] as $query) {
            $this->client->request('GET', $this->url().$query);

            self::assertResponseIsSuccessful();
            self::assertSame(['new', 'a', 'b', 'classic', 'undated'], $this->titles(), $query);
        }
        self::assertSame([2026, 2026, 2026, 2019, null], array_column($this->tracks(), 'foundYear'));
    }

    #[Test]
    public function a_track_without_key_and_bpm_is_found_too(): void
    {
        $this->givenLiked([FakeSource::track('silent', null, null, released: null)]);

        $this->search('silent');

        self::assertSame(['silent'], $this->titles());
        $found = $this->tracks()[0];
        self::assertIsArray($found);
        self::assertNull($found['key']);
        self::assertNull($found['bpm']);
        self::assertSame(1, $found['bpmFactor']);
        self::assertNull($found['releaseYear']);
    }

    #[Test]
    public function a_recording_comes_once_with_the_reference_she_liked_last_and_is_in_the_playlist_under_any(): void
    {
        $isrc = 'FIXTR2600001';
        $this->given(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items([['album', '2026-11-01T00:00:00+00:00']])),
                new FakePlaylist('other', 'Other', true, 's2', FakeSource::items(['album', 'single']))],
            [FakeSource::track('album', isrc: $isrc, title: 'Twice'), FakeSource::track('single', isrc: $isrc, title: 'Twice'), FakeSource::track('remaster', isrc: $isrc, title: 'Twice')],
            [new FakeItem('single', '2026-03-01T00:00:00+00:00'), new FakeItem('remaster', '2026-04-01T00:00:00+00:00')],
        );

        $this->search('twice');

        self::assertSame(1, $this->json()['total']);
        self::assertSame(['remaster'], array_column($this->tracks(), 'reference'));
        self::assertSame([true], array_column($this->tracks(), 'inPlaylist'));
    }

    #[Test]
    public function fifty_at_most_with_how_many_there_are(): void
    {
        $this->givenLiked(array_map(static fn (int $n): FakeTrack => FakeSource::track(\sprintf('track %02d', $n)), range(1, 53)));

        $this->search('track');

        self::assertSame(53, $this->json()['total']);
        self::assertSame(array_map(static fn (int $n): string => \sprintf('track %02d', $n), range(1, 50)), $this->titles());
    }

    #[Test]
    public function only_what_is_in_her_own_library(): void
    {
        $this->givenLiked([FakeSource::track('mine')], [FakeSource::track('in no list of hers')]);
        $connection = $this->service(Connection::class);
        TestUser::insert($connection, self::OTHER_USER, 'Someone else');
        $connection->executeStatement('UPDATE liked_song SET user_id = :other', ['other' => self::OTHER_USER]);
        $connection->executeStatement('UPDATE found_on SET user_id = :other', ['other' => self::OTHER_USER]);

        $this->search('mine');

        self::assertResponseIsSuccessful();
        self::assertSame(['tracks' => [], 'total' => 0], $this->json());

        // And her playlist is no way in for the other user.
        $url = $this->url();
        $this->logIn(self::OTHER_USER, 'Someone else');
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->client->request('GET', '/api/playlists/019ab0c0-1111-7000-8000-000000000009/library-tracks');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function badQueries(): iterable
    {
        yield 'no UTF-8' => ['?q=%FF'];
        yield 'a NUL byte' => ['?q=cop%00per'];
    }

    #[Test]
    #[DataProvider('badQueries')]
    public function a_bad_query_answers_400_invalid_query(string $query): void
    {
        $this->givenLiked([]);

        $this->client->request('GET', $this->url().$query);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_query', $this->json()['error']);
    }

    /**
     * An empty playlist "Set" and these tracks, liked at the same moment; `$loose` are in the source but in no list of hers.
     *
     * @param list<FakeTrack> $tracks
     * @param list<FakeTrack> $loose
     */
    private function givenLiked(array $tracks, array $loose = []): void
    {
        $this->given([new FakePlaylist('set', 'Set', true, 's1', [])], [...$tracks, ...$loose], FakeSource::items(array_map(static fn (FakeTrack $track): string => $track->id, $tracks)));
    }

    /**
     * @param list<FakePlaylist> $playlists
     * @param list<FakeTrack>    $tracks
     * @param list<FakeItem>     $liked
     */
    private function given(array $playlists, array $tracks, array $liked): void
    {
        $this->service(FakeSourceStore::class)->save(new FakeSourceState($playlists, $tracks, $liked));
        $this->readLibrary();
    }

    private function url(string $playlist = 'Set'): string
    {
        return \sprintf('/api/playlists/%s/library-tracks', $this->playlistId($playlist));
    }

    private function search(string $query, string $playlist = 'Set'): void
    {
        $this->client->request('GET', $this->url($playlist).'?q='.rawurlencode($query));
    }

    /** @param array<string, string|float> $body */
    private function command(string $name, array $body): void
    {
        $this->client->request('POST', '/api/commands/'.$name, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($body, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);
    }

    /** @return array<mixed> */
    private function tracks(): array
    {
        $tracks = $this->json()['tracks'];
        self::assertIsArray($tracks);

        return $tracks;
    }

    /** @return list<mixed> */
    private function titles(): array
    {
        return array_column($this->tracks(), 'title');
    }
}
