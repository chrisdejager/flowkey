<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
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
            [['Iron Lattice', 2025], ['Basalt Choir', 2025], ['Night Market Loop', 2025], ['Tremor Garden', 2025], ['Ember Path', 2024],
                ['Velvet Static', 2024], ['Paper Thunder', 2024], ['Hollow Sun', 2024], ['Red Clay Dance', 2023], ['Stone Circle', 2021]],
            array_map(static fn (mixed $s): array => \is_array($s) ? [$s['title'], $s['foundYear']] : [], $body['suggestions']),
        );
        self::assertSame(
            ['title' => 'Iron Lattice', 'artists' => ['Mika Holm'], 'key' => '9A', 'bpm' => 117.02, 'foundYear' => 2025, 'releaseYear' => 2026,
                'source' => 'fake', 'reference' => 'Xr3wsk4HtE2keQBZ8PVcAu', 'labels' => []],
            $body['suggestions'][0],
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
}
