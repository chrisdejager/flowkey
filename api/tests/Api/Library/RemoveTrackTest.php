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

/** POST /api/commands/remove-track on the fixture sample: "Copper Wire" is at position 5 of the set. */
final class RemoveTrackTest extends ApiTestCase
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

    #[Test]
    public function remove_answers_204_and_the_fake_source_loses_only_that_item(): void
    {
        $before = $this->sourceItems();

        $this->remove(5, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        $expected = $before;
        array_splice($expected, 5, 1);
        self::assertSame($expected, $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_track_in_the_set_twice_loses_only_the_item_at_the_position(): void
    {
        $this->insertCopperWireAt(0);
        self::assertSame([0, 6], array_keys($this->sourceItems(), self::COPPER_WIRE, true));

        $this->remove(0, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([5], array_keys($this->sourceItems(), self::COPPER_WIRE, true), 'the one that was at 6 is at 5 now');
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_removed_track_can_be_suggested_again(): void
    {
        self::assertNotContains('Copper Wire', $this->suggestedTitles());

        $this->remove(5, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(204);
        self::assertContains('Copper Wire', $this->suggestedTitles());
    }

    #[Test]
    public function stale_snapshot_answers_409_playlist_changed(): void
    {
        $before = $this->sourceItems();

        $this->remove(5, self::COPPER_WIRE, snapshot: 'an-old-snapshot');

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_playlist_the_dj_cannot_edit_answers_409_playlist_not_editable(): void
    {
        $this->remove(0, self::COPPER_WIRE, playlist: 'Afterglow favourites');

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

        $this->remove(5, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('change_refused', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_playlist_changed_in_spotify_meanwhile_is_reloaded_and_answers_409_playlist_changed(): void
    {
        // The DJ inserted a track at the top in Spotify, so position 5 holds another track there now; the snapshot id
        // Spotify hands out is still the old one (its cached minute).
        $this->service(FakeSourceStore::class)->change(static function (FakeSourceState $state): FakeSourceState {
            $set = $state->playlist(self::SET_ID);

            return $state->withPlaylist(new FakePlaylist($set->id, $set->name, $set->editable, $set->snapshot, [new FakeItem(self::WARM_FIELD), ...$set->items]));
        });
        $before = $this->sourceItems();

        $this->remove(5, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertSame($before, $this->sourceItems(), 'the neighbour of Copper Wire is not removed');
        $this->assertTheIndexEqualsTheSource();
    }

    #[Test]
    public function a_busy_source_answers_503_source_unavailable(): void
    {
        $this->service(FakeMusicSource::class)->busyNext();
        $before = $this->sourceItems();

        $this->remove(5, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(503);
        self::assertSame('source_unavailable', $this->json()['error']);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function double_submit_removes_once(): void
    {
        $snapshot = $this->snapshot();

        $this->remove(5, self::COPPER_WIRE, snapshot: $snapshot);
        self::assertResponseStatusCodeSame(204);
        $this->remove(5, self::COPPER_WIRE, snapshot: $snapshot);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('playlist_changed', $this->json()['error']);
        self::assertCount(6, $this->sourceItems());
    }

    #[Test]
    public function another_track_at_the_position_is_a_bug_and_changes_nothing(): void
    {
        $before = $this->sourceItems();

        $this->remove(5, self::WARM_FIELD);

        self::assertResponseStatusCodeSame(500);
        self::assertSame($before, $this->sourceItems());
    }

    #[Test]
    public function a_position_without_an_item_answers_404_no_item_at_position(): void
    {
        $this->remove(7, self::COPPER_WIRE);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('no_item_at_position', $this->json()['error']);
    }

    #[Test]
    public function an_unknown_playlist_answers_404_unknown_playlist(): void
    {
        $this->post(['playlistId' => '019ab0c0-1111-7000-8000-000000000001', 'snapshotId' => 's', 'position' => 0, 'source' => 'fake',
            'reference' => self::COPPER_WIRE]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('unknown_playlist', $this->json()['error']);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedBodies(): iterable
    {
        $valid = '"playlistId": "019ab0c0-1111-7000-8000-000000000001", "snapshotId": "s", "position": 0, "source": "fake", "reference": "r"';
        yield 'no JSON' => ['position=0'];
        yield 'a missing field' => ['{"playlistId": "019ab0c0-1111-7000-8000-000000000001", "snapshotId": "s", "position": 0, "source": "fake"}'];
        yield 'a negative position' => [str_replace('"position": 0', '"position": -1', '{'.$valid.'}')];
        yield 'an unknown source' => [str_replace('"source": "fake"', '"source": "tidal"', '{'.$valid.'}')];
        yield 'an empty reference' => [str_replace('"reference": "r"', '"reference": ""', '{'.$valid.'}')];
    }

    #[Test]
    #[DataProvider('malformedBodies')]
    public function a_malformed_body_answers_400_invalid_command(string $body): void
    {
        $this->client->request('POST', '/api/commands/remove-track', server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_command', $this->json()['error']);
    }

    private function remove(int $position, string $reference, ?string $snapshot = null, string $playlist = self::SET): void
    {
        $this->post(['playlistId' => $this->playlistId($playlist), 'snapshotId' => $snapshot ?? $this->snapshot($playlist), 'position' => $position,
            'source' => 'fake', 'reference' => $reference]);
    }

    private function insertCopperWireAt(int $position): void
    {
        $this->client->request('POST', '/api/commands/insert-track', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'playlistId' => $this->playlistId(self::SET), 'snapshotId' => $this->snapshot(), 'position' => $position, 'source' => 'fake',
            'reference' => self::COPPER_WIRE], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(204);
    }

    /** @return list<string> the titles suggested for every item of the set */
    private function suggestedTitles(): array
    {
        $titles = [];
        foreach (array_keys($this->sourceItems()) as $position) {
            $this->client->request('GET', \sprintf('/api/playlists/%s/items/%d/suggestions', $this->playlistId(self::SET), $position));
            self::assertResponseIsSuccessful();
            $suggestions = $this->json()['suggestions'] ?? [];
            self::assertIsArray($suggestions);
            foreach ($suggestions as $suggestion) {
                self::assertIsArray($suggestion);
                self::assertIsString($suggestion['title']);
                $titles[] = $suggestion['title'];
            }
        }

        return array_values(array_unique($titles));
    }

    /** @param array<string, mixed> $body */
    private function post(array $body): void
    {
        $this->client->request('POST', '/api/commands/remove-track', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($body, \JSON_THROW_ON_ERROR));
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
