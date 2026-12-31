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

/** POST /api/commands/move-track on the fixture sample: "Copper Wire" is at position 5 of the 7 tracks of the set. */
final class MoveTrackTest extends ApiTestCase
{
    private const string SET = 'Perjantaitanssit 21.11.2026';
    private const string SET_ID = 'perjantaitanssit_21_11_2026';
    private const string COPPER_WIRE = 'KcoOA5EFSjtqYbKw7wKboX';
    private const string WARM_FIELD = 'D05pOY0HrKe1ljoPJgKhHr';

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->givenTheSample();
    }

    /** @return iterable<string, array{int}> */
    public static function places(): iterable
    {
        yield 'to the top' => [0];
        yield 'up' => [3];
        yield 'down, to the end' => [6];
    }

    #[Test]
    #[DataProvider('places')]
    public function move_answers_204_and_source_and_index_hold_the_same_order(int $to): void
    {
        $before = $this->sourceItems();
        $foundOn = $this->foundOn();

        $this->move(5, $to);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        $expected = $before;
        array_splice($expected, 5, 1);
        array_splice($expected, $to, 0, [self::COPPER_WIRE]);
        self::assertSame($expected, $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
        self::assertSame($foundOn, $this->foundOn(), 'found on does not depend on the order');
    }

    #[Test]
    public function of_a_track_in_the_set_twice_the_one_at_the_position_moves(): void
    {
        $this->insertCopperWireAt(0);
        self::assertSame([0, 6], array_keys($this->sourceItems(), self::COPPER_WIRE, true));

        $this->move(6, 2);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([0, 2], array_keys($this->sourceItems(), self::COPPER_WIRE, true));
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function to_its_own_place_answers_204_without_asking_the_source(): void
    {
        $this->service(FakeMusicSource::class)->busyNext(); // any call to the source would answer 503
        $before = $this->sourceItems();

        $this->move(5, 5);

        self::assertResponseStatusCodeSame(204);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function stale_snapshot_answers_409_playlist_changed(): void
    {
        $before = $this->sourceItems();

        $this->move(5, 0, snapshot: 'an-old-snapshot');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_playlist_the_dj_cannot_edit_answers_409_playlist_not_editable(): void
    {
        $this->move(0, 1, playlist: 'Afterglow favourites');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_not_editable', $this->json()['error']);
    }

    #[Test]
    public function a_playlist_with_a_local_file_answers_409_playlist_holds_other_entries(): void
    {
        $this->changeInSpotify(static fn (array $items): array => [...$items, FakeItem::localFile('Ukulele jam.mp3')]);
        $this->client->request('POST', '/api/commands/refresh-source-playlist', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['playlistId' => $this->playlistId(self::SET)], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);
        $before = $this->sourceItems();

        $this->move(5, 0);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_holds_other_entries', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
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

        $this->move(5, 0);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('change_refused', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_playlist_changed_in_spotify_meanwhile_is_reloaded_and_answers_409_playlist_changed(): void
    {
        // The snapshot id Spotify hands out is still the old one (its cached minute).
        $this->changeInSpotify(static fn (array $items): array => [new FakeItem(self::WARM_FIELD), ...$items]);
        $before = $this->sourceItems();

        $this->move(5, 0);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems(), 'the neighbour of Copper Wire is not moved');
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function two_moves_in_a_row_both_arrive_also_when_spotify_shows_the_first_one_late(): void
    {
        $this->service(FakeMusicSource::class)->showNextChangeLate();
        $before = $this->sourceItems();

        $this->move(5, 0);
        self::assertResponseStatusCodeSame(204);
        $this->move(6, 1, reference: $before[6]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([$before[5], $before[6], ...\array_slice($before, 0, 5)], $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_busy_source_answers_503_source_unavailable(): void
    {
        $this->service(FakeMusicSource::class)->busyNext();
        $before = $this->sourceItems();

        $this->move(5, 0);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('source_unavailable', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function double_submit_moves_once(): void
    {
        $snapshot = $this->snapshot();

        $this->move(5, 0, snapshot: $snapshot);
        self::assertResponseStatusCodeSame(204);
        $moved = $this->sourceItems();
        $this->move(5, 0, snapshot: $snapshot);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($moved, $this->sourceItems());
    }

    #[Test]
    public function another_track_at_the_position_is_a_bug_and_changes_nothing(): void
    {
        $before = $this->sourceItems();

        $this->move(5, 0, reference: self::WARM_FIELD);

        self::assertResponseStatusCodeSame(500);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_position_without_an_item_answers_404_no_item_at_position(): void
    {
        $this->move(7, 0);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('no_item_at_position', $this->json()['error']);
    }

    #[Test]
    public function a_place_outside_the_playlist_answers_400_invalid_command_and_changes_nothing(): void
    {
        $before = $this->sourceItems();

        $this->move(5, 7);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->post(json_encode(['playlistId' => '019ab0c0-1111-7000-8000-000000000001', 'snapshotId' => 's', 'from' => 0, 'to' => 1, 'source' => 'fake',
            'reference' => self::COPPER_WIRE], \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedBodies(): iterable
    {
        $valid = '{"playlistId": "019ab0c0-1111-7000-8000-000000000001", "snapshotId": "s", "from": 0, "to": 1, "source": "fake", "reference": "r"}';
        yield 'no JSON' => ['from=0'];
        yield 'no from' => [str_replace('"from": 0, ', '', $valid)];
        yield 'no to' => [str_replace('"to": 1, ', '', $valid)];
        yield 'a negative place' => [str_replace('"to": 1', '"to": -1', $valid)];
        yield 'an unknown source' => [str_replace('"fake"', '"tidal"', $valid)];
        yield 'an empty reference' => [str_replace('"r"', '""', $valid)];
    }

    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400_invalid_command(string $body): void
    {
        $this->post($body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    private function move(int $from, int $to, string $reference = self::COPPER_WIRE, ?string $snapshot = null, string $playlist = self::SET): void
    {
        $this->post(json_encode(['playlistId' => $this->playlistId($playlist), 'snapshotId' => $snapshot ?? $this->snapshot($playlist), 'from' => $from, 'to' => $to,
            'source' => 'fake', 'reference' => $reference], \JSON_THROW_ON_ERROR));
    }

    private function post(string $body): void
    {
        $this->client->request('POST', '/api/commands/move-track', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    /** @param \Closure(list<FakeItem>): list<FakeItem> $change */
    private function changeInSpotify(\Closure $change): void
    {
        $this->service(FakeSourceStore::class)->change(static function (FakeSourceState $state) use ($change): FakeSourceState {
            $set = $state->playlist(self::SET_ID);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, $set->snapshot, $change($set->items)));
        });
    }

    private function insertCopperWireAt(int $position): void
    {
        $this->client->request('POST', '/api/commands/insert-track', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'playlistId' => $this->playlistId(self::SET), 'snapshotId' => $this->snapshot(), 'position' => $position, 'source' => 'fake',
            'reference' => self::COPPER_WIRE], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);
    }

    /** @return list<array<string, mixed>> */
    private function foundOn(): array
    {
        return $this->service(Connection::class)->fetchAllAssociative('SELECT recording_id, found_on FROM found_on ORDER BY recording_id');
    }

    private function snapshot(string $playlist = self::SET): string
    {
        $snapshot = $this->service(Connection::class)->fetchOne('SELECT snapshot_id FROM playlist WHERE name = :name', ['name' => $playlist]);
        self::assertIsString($snapshot);

        return $snapshot;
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
