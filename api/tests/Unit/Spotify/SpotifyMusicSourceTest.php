<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\ItemsNotReadable;
use App\Shared\Application\SourceBusy;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Spotify\SpotifyMusicSource;
use App\Spotify\SpotifyRefused;
use App\Tests\Support\SpotifyTesting;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpotifyMusicSourceTest extends TestCase
{
    private const string PLAYLIST = '3cEYpjA9oz9GiPac4AsH4n';

    /** @var list<string> */
    private array $urls = [];

    #[Test]
    public function her_playlists_come_over_every_page_editable_when_hers_or_collaborative(): void
    {
        $source = $this->source(['me', 'playlists-1', 'playlists-2']);

        $playlists = $source->playlists();

        self::assertSame(['https://api.spotify.com/v1/me', 'https://api.spotify.com/v1/me/playlists?limit=50',
            'https://api.spotify.com/v1/me/playlists?offset=50&limit=50'], $this->urls);
        self::assertSame(['3cEYpjA9oz9GiPac4AsH4n', '5nqHUOWdzTJhYIl0D6t8cE', '7dLMMa2dQ3tMcEq8cXEDvh'], array_map(static fn ($p): string => $p->reference->externalId, $playlists));
        self::assertSame(Source::Spotify, $playlists[0]->reference->source);
        self::assertSame(['Friday Flow 2026-12', 'Warm-ups together', 'Deep Listening (by another DJ)'], array_map(static fn ($p): string => $p->name, $playlists));
        self::assertSame(['AAAAA2p3c1Rk', 'AAAAB9xQ2Lmz', 'AAAAC1kWq0Vb'], array_map(static fn ($p): string => $p->snapshot->value, $playlists));
        self::assertSame([true, true, false], array_map(static fn ($p): bool => $p->editable, $playlists));
        self::assertSame([true, true, true], array_map(static fn ($p): bool => $p->itemsKnown, $playlists));
        self::assertSame([3, 12, 40], array_map(static fn ($p): int => $p->trackCount, $playlists));
    }

    #[Test]
    public function an_empty_entry_is_skipped_and_an_empty_name_kept(): void
    {
        $playlist = ['collaborative' => false, 'id' => 'p1', 'name' => '', 'owner' => ['id' => 'her-spotify-id'], 'snapshot_id' => 's1', 'items' => ['total' => 0]];
        $source = $this->source(['me', SpotifyTesting::json(['items' => [null, $playlist], 'next' => null])]);

        $playlists = $source->playlists();

        self::assertCount(1, $playlists);
        self::assertSame('', $playlists[0]->name);
    }

    #[Test]
    public function the_items_come_from_items_over_every_page_without_local_files(): void
    {
        $source = $this->source(['items-1', 'items-2']);

        $tracks = $source->items(new PlaylistReference(Source::Spotify, self::PLAYLIST));

        self::assertSame(['https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items?limit=100',
            'https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items?offset=100&limit=100'], $this->urls);
        self::assertSame(['4uLU6hMCjMI75M1A2tKUQC', '6habFhsOp2NvshLv26DqMb'], array_map(static fn ($t): string => $t->reference->externalId, $tracks));
        self::assertEquals(new \DateTimeImmutable('2026-11-21T08:30:00Z'), $tracks[1]->addedAt);
        self::assertSame(['The Breath Band', 'Mira Vale'], $tracks[1]->artists);
    }

    #[Test]
    public function items_spotify_keeps_closed_are_not_readable(): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => 403, 'message' => 'Forbidden']], 403)]);

        $this->expectException(ItemsNotReadable::class);
        $this->expectExceptionMessage('Spotify refused GET /v1/playlists/7dLMMa2dQ3tMcEq8cXEDvh/items?limit=100 with 403.');

        $source->items(new PlaylistReference(Source::Spotify, '7dLMMa2dQ3tMcEq8cXEDvh'));
    }

    #[Test]
    public function another_refusal_of_the_items_stays_a_refusal(): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => 404]], 404)]);

        try {
            $source->items(new PlaylistReference(Source::Spotify, 'gone'));
            self::fail('A 404 should stay a refusal.');
        } catch (SpotifyRefused $refused) {
            self::assertSame(404, $refused->status);
        }
    }

    #[Test]
    public function a_rate_limit_while_reading_items_is_source_busy(): void
    {
        $source = $this->source([SpotifyTesting::json([], 429, ['retry-after' => '4'])]);

        try {
            $source->items(new PlaylistReference(Source::Spotify, self::PLAYLIST));
            self::fail('A 429 should be SourceBusy.');
        } catch (SourceBusy $busy) {
            self::assertSame(4, $busy->retryAfterSeconds);
        }
    }

    #[Test]
    public function liked_songs_come_from_her_saved_tracks(): void
    {
        $source = $this->source(['liked-songs']);

        $tracks = $source->likedSongs();

        self::assertSame(['https://api.spotify.com/v1/me/tracks?limit=50'], $this->urls);
        self::assertSame(['6habFhsOp2NvshLv26DqMb', '1sNoVZwrwkd4mEnr3t2SPa'], array_map(static fn ($t): string => $t->reference->externalId, $tracks));
        self::assertSame('2019-06', $tracks[1]->released?->toSourceString());
    }

    #[Test]
    public function the_snapshot_id_is_asked_on_its_own(): void
    {
        $source = $this->source([SpotifyTesting::json(['snapshot_id' => 'AAAAD7new'])]);

        self::assertSame('AAAAD7new', $source->snapshotOf(new PlaylistReference(Source::Spotify, self::PLAYLIST))->value);
        self::assertSame(['https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n?fields=snapshot_id'], $this->urls);
    }

    #[Test]
    public function changes_are_refused_without_a_call(): void
    {
        $source = $this->source([]);
        $playlist = new PlaylistReference(Source::Spotify, self::PLAYLIST);
        $track = new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC');

        foreach ([
            static fn () => $source->insert($playlist, new Position(0), $track),
            static fn () => $source->remove($playlist, new Position(0), $track, new SnapshotId('s')),
        ] as $change) {
            try {
                $change();
                self::fail('A change should be refused.');
            } catch (ChangeRefused $refused) {
                self::assertSame('Flowkey does not change Spotify playlists yet.', $refused->getMessage());
            }
        }
        self::assertSame([], $this->urls);
    }

    /** @param list<string|MockResponse> $answers fixture names or responses, in the order of the calls */
    private function source(array $answers): SpotifyMusicSource
    {
        $urls = &$this->urls;

        return new SpotifyMusicSource(SpotifyTesting::api(static function (string $method, string $url) use (&$urls, &$answers): MockResponse {
            $urls[] = $url;
            $answer = array_shift($answers) ?? throw new \LogicException('No answer left for '.$url);

            return \is_string($answer) ? SpotifyTesting::json($answer) : $answer;
        }));
    }
}
