<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/playlists/{id}/items/{position}/suggestions, on the fixture sample. */
final class SuggestionsTest extends ApiTestCase
{
    #[Test]
    public function copper_wire_gets_its_matches_newest_found_first(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/5/suggestions', $this->playlistId('Perjantaitanssit 21.11.2026')));

        self::assertResponseIsSuccessful();
        $body = $this->json();
        self::assertNull($body['reason']);
        self::assertSame(['8A', '7A', '9A', '8B'], $body['keys']);
        self::assertSame(['low' => 102.11, 'high' => 122.11], $body['bpm']);
        self::assertIsArray($body['suggestions']);
        self::assertSame(
            [['Moss & Ember', 2026], ['Iron Lattice', 2025], ['Basalt Choir', 2025], ['Night Market Loop', 2025], ['Tremor Garden', 2025], ['Ember Path', 2024],
                ['Velvet Static', 2024], ['Paper Thunder', 2024], ['Hollow Sun', 2024], ['Red Clay Dance', 2023], ['Stone Circle', 2021]], // Moss & Ember is not liked: it is in playlists only, among them the followed, read-only Afterglow favourites
            array_map(static fn (mixed $s): array => \is_array($s) ? [$s['title'], $s['foundYear']] : [], $body['suggestions']),
        );
        self::assertSame(
            ['recordingId' => $this->recordingId('Iron Lattice'), 'title' => 'Iron Lattice', 'artists' => ['Mika Holm'], 'key' => '9A', 'bpm' => 117.02,
                'bpmFactor' => 1, 'foundYear' => 2025, 'released' => '2026-04-10',
                'durationMs' => 214000, 'source' => 'fake', 'reference' => 'Xr3wsk4HtE2keQBZ8PVcAu', 'labels' => []],
            $body['suggestions'][1],
        );
    }

    #[Test]
    public function suggestions_show_their_labels(): void
    {
        $this->givenTheSample();
        $this->client->disableReboot();
        $label = '019ab0c0-2222-7000-8000-000000000001';
        $this->client->request('POST', '/api/commands/create-label', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['labelId' => $label, 'name' => 'Flowing'], \JSON_THROW_ON_ERROR));
        foreach (['Flowing 2025', 'Flowing 2026'] as $playlist) {
            $this->client->request('POST', '/api/commands/link-label-playlist', server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode(['labelId' => $label, 'playlistId' => $this->playlistId($playlist)], \JSON_THROW_ON_ERROR));
        }

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/5/suggestions', $this->playlistId('Perjantaitanssit 21.11.2026')));

        $suggestions = $this->json()['suggestions'];
        self::assertIsArray($suggestions);
        $labels = array_column($suggestions, 'labels', 'title');
        self::assertSame(['Flowing'], $labels['Red Clay Dance'], 'in Flowing 2026');
        self::assertSame([], $labels['Iron Lattice']);
    }

    #[Test]
    public function sort_release_puts_the_newest_release_first(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', $this->url('?sort=release'));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Iron Lattice' => '2026-04-10', 'Basalt Choir' => '2025-10-03', 'Ember Path' => '2024-10-18', 'Velvet Static' => '2024-07-05', 'Night Market Loop' => '2024-03-01',
                'Paper Thunder' => '2023-12-01', 'Tremor Garden' => '2021-07', 'Hollow Sun' => '2019-08-30', 'Moss & Ember' => '2017-04-14', 'Stone Circle' => '2013-05-20', 'Red Clay Dance' => '2008'],
            array_column($this->suggestions(), 'released', 'title'),
        );
    }

    #[Test]
    public function sort_bpm_puts_the_closest_first(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', $this->url('?sort=bpm'));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Basalt Choir' => 112.02, 'Night Market Loop' => 111.02, 'Hollow Sun' => 113.96, 'Velvet Static' => 110.11, 'Ember Path' => 109.11,
                'Red Clay Dance' => 108.96, 'Iron Lattice' => 117.02, 'Stone Circle' => 117.88, 'Tremor Garden' => 106.11, 'Paper Thunder' => 119.96, 'Moss & Ember' => 103.11],
            array_column($this->suggestions(), 'bpm', 'title'),
        );
    }

    #[Test]
    public function the_label_filter_keeps_tracks_with_any_chosen_label(): void
    {
        $this->givenTheSample();
        $this->client->disableReboot();
        $flowing = $this->labelFor('Flowing', ['Flowing 2025', 'Flowing 2026'], '019ab0c0-2222-7000-8000-000000000001');
        $lyrisch = $this->labelFor('Lyrisch', ['Lyrisch 2026'], '019ab0c0-2222-7000-8000-000000000002');

        $this->client->request('GET', $this->url(\sprintf('?labels=%s,%s', $flowing, $lyrisch)));

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Moss & Ember' => ['Flowing', 'Lyrisch'], 'Ember Path' => ['Flowing'], 'Hollow Sun' => ['Lyrisch'], 'Red Clay Dance' => ['Flowing']],
            array_column($this->suggestions(), 'labels', 'title'),
        );
        $this->client->request('GET', $this->url('?labels='.$lyrisch));
        self::assertSame(['Moss & Ember' => ['Flowing', 'Lyrisch'], 'Hollow Sun' => ['Lyrisch']], array_column($this->suggestions(), 'labels', 'title'));
    }

    #[Test]
    public function an_empty_labels_parameter_means_no_filter(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', $this->url('?labels=&sort=found'));

        self::assertResponseIsSuccessful();
        self::assertCount(11, $this->suggestions());
    }

    /** @return iterable<string, array{string}> */
    public static function badQueries(): iterable
    {
        yield 'unknown sort' => ['?sort=loudest'];
        yield 'empty sort' => ['?sort='];
        yield 'label that is no id' => ['?labels=flowing'];
        yield 'one good, one bad label' => ['?labels=019ab0c0-2222-7000-8000-000000000001,x'];
        yield 'trailing comma' => ['?labels=019ab0c0-2222-7000-8000-000000000001,'];
    }

    #[Test]
    #[DataProvider('badQueries')]
    public function a_bad_query_answers_400_invalid_query(string $query): void
    {
        $this->givenTheSample();

        $this->client->request('GET', $this->url($query));

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_query', $this->json()['error']);
    }

    #[Test]
    public function no_key_or_bpm_answers_reason(): void
    {
        $this->givenTheSample();
        $this->service(Connection::class)->executeStatement(
            "UPDATE audio_features SET bpm = NULL WHERE recording_id = (SELECT recording_id FROM source_reference WHERE external_id = 'KcoOA5EFSjtqYbKw7wKboX')",
        );

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/5/suggestions', $this->playlistId('Perjantaitanssit 21.11.2026')));

        self::assertResponseIsSuccessful();
        self::assertSame(['reason' => 'no_key_or_bpm', 'keys' => [], 'bpm' => null, 'suggestions' => []], $this->json());
    }

    #[Test]
    public function a_position_past_the_end_answers_404_no_item_at_position(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/7/suggestions', $this->playlistId('Perjantaitanssit 21.11.2026')));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('no_item_at_position', $this->json()['error']);
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->client->request('GET', '/api/playlists/019ab0c0-1111-7000-8000-000000000001/items/0/suggestions');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    private function url(string $query): string
    {
        return \sprintf('/api/playlists/%s/items/5/suggestions%s', $this->playlistId('Perjantaitanssit 21.11.2026'), $query);
    }

    /** @return list<array<string, mixed>> */
    private function suggestions(): array
    {
        $suggestions = $this->json()['suggestions'];
        self::assertIsArray($suggestions);

        /** @var list<array<string, mixed>> $suggestions */
        return $suggestions;
    }

    /** @param list<string> $playlists */
    private function labelFor(string $name, array $playlists, string $id): string
    {
        $this->client->request('POST', '/api/commands/create-label', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['labelId' => $id, 'name' => $name], \JSON_THROW_ON_ERROR));
        foreach ($playlists as $playlist) {
            $this->client->request('POST', '/api/commands/link-label-playlist', server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode(['labelId' => $id, 'playlistId' => $this->playlistId($playlist)], \JSON_THROW_ON_ERROR));
        }

        return $id;
    }
}
