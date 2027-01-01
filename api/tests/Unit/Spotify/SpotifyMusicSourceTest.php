<?php

declare(strict_types=1);

namespace App\Tests\Unit\Spotify;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
use App\Library\Application\Port\PermissionMissing;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Application\SourceBusy;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Spotify\SpotifyMusicSource;
use App\Spotify\SpotifyRefused;
use App\Tests\Support\SpotifyTesting;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SpotifyMusicSourceTest extends TestCase
{
    private const string PLAYLIST = '3cEYpjA9oz9GiPac4AsH4n';

    /** @var list<string> */
    private array $urls = [];

    /** @var list<string> method and url of every call */
    private array $calls = [];

    /** @var list<string> the body of every call that sent one */
    private array $bodies = [];

    private TestHandler $log;

    protected function setUp(): void
    {
        $this->log = new TestHandler();
    }

    #[Test]
    public function a_page_of_the_djs_playlists_comes_in_one_call_editable_when_the_djs_or_collaborative(): void
    {
        // The DJ's id at Spotify comes from their stored account: no call to /me per page.
        $source = $this->source(['playlists-1']);

        $page = $source->playlistPage(0);
        $playlists = $page->playlists;

        self::assertSame(['https://api.spotify.com/v1/me/playlists?limit=50&offset=0'], $this->urls);
        self::assertSame(['3cEYpjA9oz9GiPac4AsH4n', '5nqHUOWdzTJhYIl0D6t8cE'], array_map(static fn ($p): string => $p->reference->externalId, $playlists));
        self::assertSame(Source::Spotify, $playlists[0]->reference->source);
        self::assertSame(['Friday Flow 2026-12', 'Warm-ups together'], array_map(static fn ($p): string => $p->name, $playlists));
        self::assertSame(['AAAAA2p3c1Rk', 'AAAAB9xQ2Lmz'], array_map(static fn ($p): string => $p->snapshot->value, $playlists));
        self::assertSame([true, true], array_map(static fn ($p): bool => $p->editable, $playlists));
        self::assertSame([true, true], array_map(static fn ($p): bool => $p->itemsKnown, $playlists));
        self::assertSame([3, 12], array_map(static fn ($p): int => $p->trackCount, $playlists));
        self::assertSame([3, 50], [$page->total, $page->nextOffset]);
    }

    #[Test]
    public function the_last_page_has_no_next_offset_and_a_playlist_of_another_dj_is_not_editable(): void
    {
        $source = $this->source(['playlists-2']);

        $page = $source->playlistPage(50);

        self::assertSame(['https://api.spotify.com/v1/me/playlists?limit=50&offset=50'], $this->urls);
        self::assertSame(['7dLMMa2dQ3tMcEq8cXEDvh'], array_map(static fn ($p): string => $p->reference->externalId, $page->playlists));
        self::assertSame([false], array_map(static fn ($p): bool => $p->editable, $page->playlists));
        self::assertSame([40], array_map(static fn ($p): int => $p->trackCount, $page->playlists));
        self::assertSame([3, null], [$page->total, $page->nextOffset]);
    }

    #[Test]
    public function an_empty_entry_is_skipped_and_an_empty_name_kept(): void
    {
        $playlist = ['collaborative' => false, 'id' => 'p1', 'name' => '', 'owner' => ['id' => 'dj-spotify-id'], 'snapshot_id' => 's1', 'items' => ['total' => 0]];
        $source = $this->source([SpotifyTesting::json(['items' => [null, $playlist], 'next' => null, 'total' => 2])]);

        $playlists = $source->playlistPage(0)->playlists;

        self::assertCount(1, $playlists);
        self::assertSame('', $playlists[0]->name);
    }

    #[Test]
    public function the_items_come_from_items_over_every_page_with_local_files_apart_at_their_positions(): void
    {
        $source = $this->source(['items-1', 'items-2']);

        $items = $source->items(new PlaylistReference(Source::Spotify, self::PLAYLIST));
        $tracks = $items->tracks;

        self::assertSame(['https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items?limit=100&additional_types=track%2Cepisode',
            'https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items?offset=100&limit=100'], $this->urls);
        self::assertSame(['4uLU6hMCjMI75M1A2tKUQC', '6habFhsOp2NvshLv26DqMb'], array_map(static fn ($t): string => $t->reference->externalId, $tracks));
        self::assertEquals(new \DateTimeImmutable('2026-11-21T08:30:00Z'), $tracks[1]->addedAt);
        self::assertSame(['The Breath Band', 'Mira Vale'], $tracks[1]->artists);
        self::assertEquals([new OtherEntry(new Position(1), OtherEntryKind::LocalFile, 'Drum Circle', 'Someone')], $items->otherEntries);
    }

    #[Test]
    public function an_episode_a_track_spotify_took_away_and_an_empty_entry_are_other_entries_too(): void
    {
        // An empty entry still takes a position: left out, every position after it would be one off Spotify's.
        $episode = ['added_at' => null, 'is_local' => false, 'item' => ['type' => 'episode', 'id' => 'ep1', 'name' => 'E', 'duration_ms' => 1]];
        $source = $this->source([SpotifyTesting::json(['items' => [$episode, ['added_at' => null, 'is_local' => false, 'item' => null], null], 'next' => null])]);

        $items = $source->items(new PlaylistReference(Source::Spotify, self::PLAYLIST));

        self::assertSame([], $items->tracks);
        self::assertSame([[0, OtherEntryKind::Episode], [1, OtherEntryKind::Unavailable], [2, OtherEntryKind::Unavailable]],
            array_map(static fn (OtherEntry $entry): array => [$entry->position->value, $entry->kind], $items->otherEntries));
    }

    #[Test]
    public function items_spotify_keeps_closed_are_not_readable(): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => 403, 'message' => 'Forbidden']], 403)]);

        $this->expectException(ItemsNotReadable::class);
        $this->expectExceptionMessage('Spotify refused GET /v1/playlists/7dLMMa2dQ3tMcEq8cXEDvh/items?limit=100&additional_types=track%2Cepisode with 403.');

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
    public function liked_songs_come_from_the_djs_saved_tracks(): void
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
    public function create_posts_only_the_name_and_returns_the_new_playlist(): void
    {
        $source = $this->source([SpotifyTesting::json(['id' => self::PLAYLIST, 'name' => 'Friday 9.1.2027', 'public' => true, 'snapshot_id' => 'AAAAAnew'], 201)]);

        $created = $source->create(new PlaylistName('Friday 9.1.2027'));

        self::assertEquals(new CreatedPlaylist(new PlaylistReference(Source::Spotify, self::PLAYLIST), new SnapshotId('AAAAAnew')), $created);
        self::assertSame(['POST https://api.spotify.com/v1/me/playlists'], $this->calls);
        self::assertSame(['{"name":"Friday 9.1.2027"}'], $this->bodies, 'Spotify ignores `public: false`');
        $logged = json_encode($this->log->getRecords(), \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('me\/playlists', $logged);
        self::assertStringNotContainsString('Friday', $logged, 'their name for it stays out of the logs');
    }

    #[Test]
    public function insert_posts_the_track_uri_at_the_position_and_returns_the_new_snapshot(): void
    {
        $source = $this->source([SpotifyTesting::json(['snapshot_id' => 'AAAAE1ins'], 201)]);

        $snapshot = $source->insert(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position(3), new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'));

        self::assertSame('AAAAE1ins', $snapshot->value);
        self::assertSame(['POST https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items'], $this->calls);
        self::assertSame(['{"uris":["spotify:track:4uLU6hMCjMI75M1A2tKUQC"],"position":3}'], $this->bodies);
    }

    #[Test]
    public function remove_deletes_by_a_top_level_position_only_and_returns_the_new_snapshot(): void
    {
        $source = $this->source([SpotifyTesting::json(['snapshot_id' => 'AAAAF2rem'])]);

        $snapshot = $source->remove(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position(2), new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'),
            new SnapshotId('AAAAE1ins'));

        self::assertSame('AAAAF2rem', $snapshot->value);
        self::assertSame(['DELETE https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items'], $this->calls);
        self::assertSame(['{"positions":[2]}'], $this->bodies, 'never by uri: that removes every copy');
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function moves(): iterable
    {
        yield 'up: before the entry that is there now' => [3, 0, '{"range_start":3,"insert_before":0,"range_length":1}'];
        yield 'down: Spotify counts before the track is taken out' => [0, 3, '{"range_start":0,"insert_before":4,"range_length":1}'];
        yield 'one up' => [2, 1, '{"range_start":2,"insert_before":1,"range_length":1}'];
        yield 'one down' => [1, 2, '{"range_start":1,"insert_before":3,"range_length":1}'];
        yield 'where it is: before itself' => [2, 2, '{"range_start":2,"insert_before":2,"range_length":1}'];
    }

    /** The same call with `uris` replaces the whole playlist, so the body is pinned to the letter. */
    #[Test]
    #[DataProvider('moves')]
    public function move_puts_two_positions_and_nothing_else_and_returns_the_new_snapshot(int $from, int $to, string $body): void
    {
        $source = $this->source([SpotifyTesting::json(['snapshot_id' => 'AAAAG3mov'])]);

        $snapshot = $source->move(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position($from), new Position($to));

        self::assertSame('AAAAG3mov', $snapshot->value);
        self::assertSame(['PUT https://api.spotify.com/v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items'], $this->calls);
        self::assertSame([$body], $this->bodies);
    }

    /** @return iterable<string, array{int}> */
    public static function refusedChanges(): iterable
    {
        yield 'a position past the end' => [400];
        yield 'not theirs' => [403];
        yield 'gone' => [404];
    }

    #[Test]
    #[DataProvider('refusedChanges')]
    public function a_change_spotify_refuses_as_wrong_or_not_allowed_is_change_refused(int $status): void
    {
        $source = $this->source(array_fill(0, 3, SpotifyTesting::json(['error' => ['status' => $status]], $status)));
        $playlist = new PlaylistReference(Source::Spotify, self::PLAYLIST);
        $track = new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC');

        foreach ([
            'POST' => static fn () => $source->insert($playlist, new Position(99), $track),
            'DELETE' => static fn () => $source->remove($playlist, new Position(99), $track, new SnapshotId('s')),
            'PUT' => static fn () => $source->move($playlist, new Position(99), new Position(0)),
        ] as $method => $change) {
            try {
                $change();
                self::fail('A change should be refused.');
            } catch (ChangeRefused $refused) {
                self::assertSame(\sprintf('Spotify refused %s /v1/playlists/3cEYpjA9oz9GiPac4AsH4n/items with %d.', $method, $status), $refused->getMessage());
                self::assertInstanceOf(SpotifyRefused::class, $refused->getPrevious());
            }
        }
    }

    #[Test]
    #[DataProvider('refusedChanges')]
    public function a_create_spotify_refuses_as_wrong_or_not_allowed_is_change_refused_and_never_names_the_playlist(int $status): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => $status]], $status)]);

        try {
            $source->create(new PlaylistName('Friday'));
            self::fail('The create should be refused.');
        } catch (ChangeRefused $refused) {
            self::assertSame(\sprintf('Spotify refused POST /v1/me/playlists with %d.', $status), $refused->getMessage());
        }
    }

    private const array TRACK = ['id' => '4uLU6hMCjMI75M1A2tKUQC', 'type' => 'track', 'name' => 'Sunday Bells', 'artists' => [['name' => 'Ama Lindqvist']],
        'duration_ms' => 305000, 'external_ids' => ['isrc' => 'FI0000000001'], 'album' => ['release_date' => '2024-05', 'release_date_precision' => 'month']];

    #[Test]
    public function like_saves_the_track_in_the_library_and_returns_it_as_added_now(): void
    {
        $source = $this->source([SpotifyTesting::json(self::TRACK), new MockResponse('')]);

        $liked = $source->like(new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'), new \DateTimeImmutable('2027-01-01T20:00:00+00:00'));

        self::assertSame(['GET https://api.spotify.com/v1/tracks/4uLU6hMCjMI75M1A2tKUQC',
            'PUT https://api.spotify.com/v1/me/library?uris=spotify:track:4uLU6hMCjMI75M1A2tKUQC'], $this->calls);
        self::assertSame(['4uLU6hMCjMI75M1A2tKUQC', 'Sunday Bells', ['Ama Lindqvist'], 305000, 'FI0000000001', '2027-01-01T20:00:00+00:00'],
            [$liked->reference->externalId, $liked->title, $liked->artists, $liked->durationMs, $liked->isrc, $liked->addedAt?->format(\DATE_ATOM)]);
    }

    #[Test]
    public function a_like_their_login_does_not_allow_yet_misses_a_permission(): void
    {
        $source = $this->source([SpotifyTesting::json(self::TRACK), SpotifyTesting::json(['error' => ['status' => 403]], 403)]);

        try {
            $source->like(new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'), new \DateTimeImmutable());
            self::fail('The like should be refused.');
        } catch (PermissionMissing $missing) {
            self::assertSame('Spotify refused PUT /v1/me/library?uris=spotify:track:4uLU6hMCjMI75M1A2tKUQC with 403.', $missing->getMessage());
            self::assertInstanceOf(SpotifyRefused::class, $missing->getPrevious());
        }
    }

    #[Test]
    public function a_track_spotify_does_not_have_is_not_liked(): void
    {
        $unknown = $this->source([SpotifyTesting::json(['error' => ['status' => 404]], 404)]);
        $withoutId = $this->source([SpotifyTesting::json(['id' => null] + self::TRACK)]);

        foreach ([$unknown, $withoutId] as $source) {
            try {
                $source->like(new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'), new \DateTimeImmutable());
                self::fail('The like should be refused.');
            } catch (ChangeRefused) {
                self::assertSame('GET https://api.spotify.com/v1/tracks/4uLU6hMCjMI75M1A2tKUQC', array_last($this->calls));
            }
        }
    }

    #[Test]
    public function another_refusal_of_a_change_stays_a_refusal(): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => 409]], 409)]);

        try {
            $source->insert(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position(0), new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'));
            self::fail('A 409 should stay a refusal.');
        } catch (SpotifyRefused $refused) {
            self::assertSame(409, $refused->status);
        }
    }

    #[Test]
    public function a_token_spotify_no_longer_accepts_is_no_refused_change_but_a_login_again(): void
    {
        $source = $this->source([SpotifyTesting::json(['error' => ['status' => 401]], 401)]);

        $this->expectException(NotLoggedIn::class);

        $source->insert(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position(0), new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'));
    }

    #[Test]
    public function a_rate_limit_on_a_change_is_source_busy(): void
    {
        $source = $this->source([SpotifyTesting::json([], 429, ['retry-after' => '2'])]);

        $this->expectException(SourceBusy::class);

        $source->remove(new PlaylistReference(Source::Spotify, self::PLAYLIST), new Position(0), new TrackReference(Source::Spotify, '4uLU6hMCjMI75M1A2tKUQC'), new SnapshotId('s'));
    }

    /** @param list<string|MockResponse> $answers fixture names or responses, in the order of the calls */
    private function source(array $answers): SpotifyMusicSource
    {
        $urls = &$this->urls;
        $calls = &$this->calls;
        $bodies = &$this->bodies;

        return new SpotifyMusicSource(SpotifyTesting::api(static function (string $method, string $url, array $options) use (&$urls, &$calls, &$bodies, &$answers): MockResponse {
            $urls[] = $url;
            $calls[] = $method.' '.$url;
            if (\is_string($options['body'] ?? null) && '' !== $options['body']) {
                $bodies[] = $options['body'];
            }
            $answer = array_shift($answers) ?? throw new \LogicException('No answer left for '.$url);

            return \is_string($answer) ? SpotifyTesting::json($answer) : $answer;
        }, $this->log), SpotifyTesting::accessTokens(accountId: 'dj-spotify-id'));
    }
}
