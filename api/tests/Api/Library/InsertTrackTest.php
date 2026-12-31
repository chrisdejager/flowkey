<?php

declare(strict_types=1);

namespace App\Tests\Api\Library;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Tests\Api\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** POST /api/commands/insert-track on the fixture sample: "Basalt Choir" next to "Copper Wire" (position 5). */
final class InsertTrackTest extends ApiTestCase
{
    private const string SET = 'Perjantaitanssit 21.11.2026';
    private const string SET_ID = 'perjantaitanssit_21_11_2026';
    private const string BASALT_CHOIR = 'En4g7xwXRfYqPjzGOVHUxw'; // the reference in the DJ's Liked songs
    private const string COPPER_WIRE = 'KcoOA5EFSjtqYbKw7wKboX';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot(); // one container for all requests of a test, as in the app: the fake source stays
        $this->givenTheSample();
    }

    #[Test]
    public function insert_below_answers_204_and_the_fake_source_has_the_track_there(): void
    {
        $before = $this->sourceItems();

        $this->insert(6);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        $expected = $before;
        array_splice($expected, 6, 0, [self::BASALT_CHOIR]);
        self::assertSame($expected, $this->sourceItems());
        self::assertSame(self::COPPER_WIRE, $this->sourceItems()[5]);
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function insert_above_puts_the_track_at_the_selected_position(): void
    {
        $this->insert(5);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([self::BASALT_CHOIR, self::COPPER_WIRE], \array_slice($this->sourceItems(), 5, 2));
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function stale_snapshot_answers_409_playlist_changed(): void
    {
        $before = $this->sourceItems();

        $this->insert(6, snapshot: 'an-old-snapshot');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_playlist_the_dj_cannot_edit_answers_409_playlist_not_editable(): void
    {
        $this->insert(0, playlist: 'Afterglow favourites');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_not_editable', $this->json()['error']);
    }

    #[Test]
    public function refused_change_answers_409_and_the_index_equals_the_source(): void
    {
        // A new snapshot id with the same tracks (the DJ changed the description in Spotify): the check before the
        // change passes, the reload after the refusal takes the snapshot over.
        $this->service(FakeSourceStore::class)->change(static function (FakeSourceState $state): FakeSourceState {
            $set = $state->playlist(self::SET_ID);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, 'described', $set->items));
        });
        $this->service(FakeMusicSource::class)->refuseNextChange();
        $before = $this->sourceItems();

        $this->insert(6);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('change_refused', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_playlist_changed_in_spotify_meanwhile_is_reloaded_and_answers_409_playlist_changed(): void
    {
        // The DJ removed the first track in Spotify; Spotify still hands out the old snapshot id (its cached minute).
        $this->changeTheSetBehindTheAppsBack(static fn (FakePlaylist $set): array => \array_slice($set->items, 1));
        $before = $this->sourceItems();

        $this->insert(6);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems(), 'nothing inserted at a position the DJ did not see');
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_playlist_with_a_local_file_answers_409_playlist_holds_other_entries(): void
    {
        $this->service(FakeSourceStore::class)->change(static function (FakeSourceState $state): FakeSourceState {
            $set = $state->playlist(self::SET_ID);
            $items = [FakeItem::localFile('Intro.mp3'), ...$set->items];

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, FakePlaylist::snapshotOf($items), $items));
        });
        $this->readLibrary();
        $before = $this->sourceItems();

        $this->insert(6);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_holds_other_entries', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_busy_source_answers_503_source_unavailable(): void
    {
        $this->service(FakeMusicSource::class)->busyNext();
        $before = $this->sourceItems();

        $this->insert(6);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('source_unavailable', $this->json()['error']);
        self::assertArrayNotHasKey('retryAt', $this->json());
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_source_that_names_when_it_answers_again_says_so_in_the_503(): void
    {
        $this->service(FakeMusicSource::class)->busyNext(new \DateTimeImmutable('2026-12-19T14:30:00+01:00'));

        $this->insert(6);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('source_unavailable', $this->json()['error']);
        self::assertSame('2026-12-19T13:30:00+00:00', $this->json()['retryAt']);
        self::assertArrayHasKey('requestId', $this->json());
    }

    #[Test]
    public function double_submit_inserts_once(): void
    {
        $snapshot = $this->snapshot();

        $this->insert(6, snapshot: $snapshot);
        self::assertResponseStatusCodeSame(204);
        $this->insert(6, snapshot: $snapshot);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertCount(1, array_keys($this->sourceItems(), self::BASALT_CHOIR, true));
    }

    #[Test]
    public function an_inserted_track_without_a_found_on_is_found_now(): void
    {
        $this->service(Connection::class)->executeStatement(
            'DELETE FROM found_on WHERE recording_id = (SELECT recording_id FROM source_reference WHERE external_id = :id)', ['id' => self::BASALT_CHOIR]);

        $this->insert(6);

        self::assertResponseStatusCodeSame(204);
        $foundOn = $this->service(Connection::class)->fetchOne(
            'SELECT found_on FROM found_on WHERE recording_id = (SELECT recording_id FROM source_reference WHERE external_id = :id)', ['id' => self::BASALT_CHOIR]);
        self::assertIsString($foundOn);
        self::assertEqualsWithDelta(time(), new \DateTimeImmutable($foundOn)->getTimestamp(), 5);
    }

    #[Test]
    public function an_earlier_found_on_stays(): void
    {
        $connection = $this->service(Connection::class);
        $query = 'SELECT found_on FROM found_on WHERE recording_id = (SELECT recording_id FROM source_reference WHERE external_id = :id)';
        $before = $connection->fetchOne($query, ['id' => self::BASALT_CHOIR]);

        $this->insert(6);

        self::assertResponseStatusCodeSame(204);
        self::assertSame($before, $connection->fetchOne($query, ['id' => self::BASALT_CHOIR]));
    }

    #[Test]
    public function a_track_the_index_does_not_know_is_a_bug_and_changes_nothing(): void
    {
        $before = $this->sourceItems();

        $this->post(['playlistId' => $this->playlistId(self::SET), 'snapshotId' => $this->snapshot(), 'position' => 0, 'source' => 'fake', 'reference' => 'no-such-track']);

        self::assertResponseStatusCodeSame(500);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->post(['playlistId' => '019ab0c0-1111-7000-8000-000000000001', 'snapshotId' => 's', 'position' => 0, 'source' => 'fake',
            'reference' => self::BASALT_CHOIR]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedBodies(): iterable
    {
        $valid = '"playlistId": "019ab0c0-1111-7000-8000-000000000001", "snapshotId": "s", "position": 0, "source": "fake", "reference": "r"';
        yield 'no JSON' => ['position=0'];
        yield 'not an object' => ['[1]'];
        yield 'a missing field' => ['{"playlistId": "019ab0c0-1111-7000-8000-000000000001", "snapshotId": "s", "position": 0, "source": "fake"}'];
        yield 'a playlist id that is no uuid' => [str_replace('019ab0c0-1111-7000-8000-000000000001', 'abc', '{'.$valid.'}')];
        yield 'a position as a string' => [str_replace('"position": 0', '"position": "0"', '{'.$valid.'}')];
        yield 'a negative position' => [str_replace('"position": 0', '"position": -1', '{'.$valid.'}')];
        yield 'an empty snapshot' => [str_replace('"snapshotId": "s"', '"snapshotId": ""', '{'.$valid.'}')];
        yield 'an unknown source' => [str_replace('"source": "fake"', '"source": "tidal"', '{'.$valid.'}')];
        yield 'an empty reference' => [str_replace('"reference": "r"', '"reference": ""', '{'.$valid.'}')];
        yield 'a reference as a number' => [str_replace('"reference": "r"', '"reference": 7', '{'.$valid.'}')];
    }

    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400_invalid_command(string $body): void
    {
        $this->client->request('POST', '/api/commands/insert-track', server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    private function insert(int $position, ?string $snapshot = null, string $playlist = self::SET): void
    {
        $this->post(['playlistId' => $this->playlistId($playlist), 'snapshotId' => $snapshot ?? $this->snapshot($playlist), 'position' => $position,
            'source' => 'fake', 'reference' => self::BASALT_CHOIR]);
    }

    /** @param array<string, mixed> $body */
    private function post(array $body): void
    {
        $this->client->request('POST', '/api/commands/insert-track', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function snapshot(string $playlist = self::SET): string
    {
        $snapshot = $this->service(Connection::class)->fetchOne('SELECT snapshot_id FROM playlist WHERE name = :name', ['name' => $playlist]);
        self::assertIsString($snapshot);

        return $snapshot;
    }

    /**
     * The set in the fake source gets other items, with the snapshot id it had (Spotify's is cached for a minute).
     *
     * @param \Closure(FakePlaylist): list<FakeItem> $items
     */
    private function changeTheSetBehindTheAppsBack(\Closure $items): void
    {
        $this->service(FakeSourceStore::class)->change(static function (FakeSourceState $state) use ($items): FakeSourceState {
            $set = $state->playlist(self::SET_ID);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, $set->snapshot, $items($set)));
        });
    }

    /** @return list<string> the track ids of the set in the fake source, in order */
    private function sourceItems(): array
    {
        return array_map(static fn (FakeItem $item): string => $item->track, $this->service(FakeSourceStore::class)->load()->playlist(self::SET_ID)->items);
    }

    /** The set as the app shows it (GET /api/playlists/{id}) equals the set in the fake source: items and snapshot. */
    private function assertTheIndexEqualsTheSource(): void
    {
        $this->client->request('GET', '/api/playlists/'.$this->playlistId(self::SET));
        self::assertResponseIsSuccessful();
        $shown = $this->json();
        self::assertIsArray($shown['items']);

        $source = $this->service(FakeSourceStore::class)->load()->playlist(self::SET_ID);
        self::assertSame($source->snapshot, $shown['snapshotId']);
        self::assertSame(
            array_map(static fn (FakeItem $item): string => $item->track, $source->items),
            array_map(static fn (mixed $item): mixed => \is_array($item) ? $item['reference'] : null, $shown['items']),
        );
        self::assertSame(range(0, \count($source->items) - 1), array_column($shown['items'], 'position'));
    }
}
