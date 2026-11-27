<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Tests\Api\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/** GET /api/playlists/{id}/items/{position}/playlists: mode Playlists' alphabetical list. */
final class PlaylistsOfTrackTest extends ApiTestCase
{
    #[Test]
    public function lists_the_other_playlists_of_the_track_alphabetically_with_position_and_count(): void
    {
        $this->givenTheSample();
        $set = $this->playlistId('Perjantaitanssit 21.11.2026');

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/5/playlists', $set)); // Copper Wire

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(
            [['Afterglow favourites', 1, 4], ['Perjantaitanssit 12.9.2025', 8, 22], ['Perjantaitanssit 6.3.2026', 4, 10], ['Staccato 2025', 2, 3]],
            array_map(static fn (mixed $p): array => \is_array($p) ? [$p['name'], $p['position'], $p['trackCount']] : [], $body),
        );
    }

    #[Test]
    public function an_unknown_playlist_and_a_position_without_item_answer_404(): void
    {
        $this->givenTheSample();

        $this->client->request('GET', '/api/playlists/019ab0c0-9999-7000-8000-000000000000/items/0/playlists');
        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);

        $this->client->request('GET', \sprintf('/api/playlists/%s/items/99/playlists', $this->playlistId('Perjantaitanssit 21.11.2026')));
        self::assertResponseStatusCodeSame(404);
        self::assertSame('no_item_at_position', $this->json()['error']);
    }
}
