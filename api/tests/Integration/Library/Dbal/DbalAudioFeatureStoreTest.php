<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Port\FoundFeatures;
use App\Library\Application\Port\LookupAnswer;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;
use App\Library\Infrastructure\Dbal\DbalAudioFeatureStore;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\TestUser;
use PHPUnit\Framework\Attributes\Test;

final class DbalAudioFeatureStoreTest extends DatabaseTestCase
{
    private const string PLAYLIST = '019ab0c0-4444-7000-8000-000000000001';
    private const string THEIR_PLAYLIST = '019ab0c0-4444-7000-8000-000000000002';

    #[Test]
    public function the_missing_recordings_of_every_user_s_pool_come_once_liked_first_then_by_id(): void
    {
        $connection = $this->connection();
        $connection->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->insertPlaylist(self::PLAYLIST, TestUser::ID);
        $this->insertPlaylist(self::THEIR_PLAYLIST, self::OTHER_USER);
        $this->recording(1, 'listed', ['listed-too']);
        $this->recording(2, 'theirs');
        $this->recording(3, 'liked', isrc: 'ISRC3');
        $this->recording(4, 'their-liked');
        $this->recording(5, 'looked-up');
        $this->recording(6, 'nowhere');
        $this->item(self::PLAYLIST, 0, 'listed');
        $this->item(self::PLAYLIST, 1, 'listed-too');
        $this->item(self::PLAYLIST, 2, 'looked-up');
        $this->item(self::THEIR_PLAYLIST, 0, 'theirs');
        $this->item(self::THEIR_PLAYLIST, 1, 'liked');
        $connection->insert('liked_song', ['user_id' => TestUser::ID, 'source' => 'fake', 'external_id' => 'liked']);
        $connection->insert('liked_song', ['user_id' => self::OTHER_USER, 'source' => 'fake', 'external_id' => 'their-liked']);
        $connection->insert('audio_features', ['recording_id' => self::id(5), 'status' => 'not_found', 'key_origin' => 'fake', 'bpm_origin' => 'fake', 'fetched_at' => '2026-01-01T00:00:00+00:00']);
        $store = new DbalAudioFeatureStore($connection);

        $missing = $store->missing(10);

        self::assertSame([[self::id(3), 'liked', 'ISRC3'], [self::id(4), 'their-liked', null], [self::id(1), 'listed', null], [self::id(2), 'theirs', null]],
            array_map(static fn (RecordingLookup $lookup): array => [$lookup->recording->toString(), $lookup->reference->externalId, $lookup->isrc], $missing));
        self::assertSame(['Title 3', ['Ilse Dun', 'Kay'], 200_003], [$missing[0]->title, $missing[0]->artists, $missing[0]->durationMs]);
        self::assertCount(2, $store->missing(2));
    }

    #[Test]
    public function an_answer_is_saved_with_the_origin_of_each_value_once(): void
    {
        foreach ([1, 2, 3, 4] as $n) {
            $this->recording($n, 't'.$n);
        }
        $store = new DbalAudioFeatureStore($this->connection());
        $answer = new LookupAnswer([
            self::id(1) => new FoundFeatures(CamelotKey::fromString('8A'), 'first', new Bpm(112.11), 'second'),
            self::id(2) => new FoundFeatures(CamelotKey::fromString('9B'), 'first', null, null),
            self::id(3) => new FoundFeatures(null, null, new Bpm(99.0), 'second'),
        ], [self::id(4) => 'first,second']);

        $store->save($answer, new \DateTimeImmutable('2026-12-29T10:00:00+00:00'));
        $store->save(new LookupAnswer([self::id(1) => new FoundFeatures(CamelotKey::fromString('1A'), 'later', null, null)], []), new \DateTimeImmutable());
        $store->save(new LookupAnswer([], []), new \DateTimeImmutable());

        self::assertSame([
            [self::id(1), 'found', '8A', 'first', '112.110', 'second', '2026-12-29 10:00:00+00'],
            [self::id(2), 'found', '9B', 'first', null, 'first', '2026-12-29 10:00:00+00'],
            [self::id(3), 'found', null, 'second', '99.000', 'second', '2026-12-29 10:00:00+00'],
            [self::id(4), 'not_found', null, 'first,second', null, 'first,second', '2026-12-29 10:00:00+00'],
        ], $this->connection()->fetchAllNumeric('SELECT recording_id, status, camelot_key, key_origin, bpm, bpm_origin, fetched_at FROM audio_features ORDER BY 1'));
    }

    #[Test]
    public function a_recording_is_found_by_its_isrc_whatever_its_status(): void
    {
        $this->recording(1, 'other', isrc: 'NLA000000001');
        $this->recording(2, 'zz-second', ['aa-first'], isrc: 'GBDUW0000059');
        $this->connection()->insert('audio_features', ['recording_id' => self::id(2), 'status' => 'not_found', 'key_origin' => 'fake', 'bpm_origin' => 'fake', 'fetched_at' => '2026-01-01T00:00:00+00:00']);
        $store = new DbalAudioFeatureStore($this->connection());

        $recording = $store->recordingWithIsrc('gbduw0000059');

        self::assertNotNull($recording);
        self::assertSame([self::id(2), 'fake', 'aa-first', 'GBDUW0000059', 'Title 2', ['Ilse Dun', 'Kay'], 200_002],
            [$recording->recording->toString(), $recording->reference->source->value, $recording->reference->externalId, $recording->isrc, $recording->title, $recording->artists, $recording->durationMs]);
        self::assertNull($store->recordingWithIsrc('NLA000000009'));
    }

    #[Test]
    public function a_recording_is_found_by_one_of_its_artists_and_its_title_whatever_its_status(): void
    {
        $this->recording(3, 'later', title: 'Ólafur\'s Copper');
        $this->recording(2, 'zz-second', ['aa-first'], title: 'ÓLAFUR\'S copper');
        $this->recording(1, 'other');
        $this->connection()->insert('audio_features', ['recording_id' => self::id(2), 'status' => 'not_found', 'key_origin' => 'fake', 'bpm_origin' => 'fake', 'fetched_at' => '2026-01-01T00:00:00+00:00']);
        $store = new DbalAudioFeatureStore($this->connection());

        $recording = $store->recordingByArtistAndTitle('KAY', 'ólafur\'s COPPER');

        self::assertNotNull($recording);
        self::assertSame([self::id(2), 'aa-first', null, 200_002], [$recording->recording->toString(), $recording->reference->externalId, $recording->isrc, $recording->durationMs],
            'of two recordings called so always the first by id');
        self::assertNull($store->recordingByArtistAndTitle('Kay', 'Copper'), 'the whole title');
        self::assertNull($store->recordingByArtistAndTitle('Ilse', 'Title 1'), 'a whole artist');
    }

    private function insertPlaylist(string $id, string $user): void
    {
        $this->connection()->insert('playlist', ['id' => $id, 'user_id' => $user, 'source' => 'fake', 'external_id' => $id, 'name' => 'Set',
            'snapshot_id' => 's1', 'editable' => 1, 'items_known' => 1, 'track_count' => 3]);
    }

    /** @param list<string> $moreReferences other references of the same recording */
    private function recording(int $n, string $externalId, array $moreReferences = [], ?string $isrc = null, ?string $title = null): void
    {
        $this->connection()->insert('recording', ['id' => self::id($n), 'title' => $title ?? 'Title '.$n, 'artists' => '{"Ilse Dun",Kay}', 'duration_ms' => 200_000 + $n, 'isrc' => $isrc]);
        foreach ([$externalId, ...$moreReferences] as $reference) {
            $this->connection()->insert('source_reference', ['source' => 'fake', 'external_id' => $reference, 'recording_id' => self::id($n)]);
        }
    }

    private function item(string $playlist, int $position, string $externalId): void
    {
        $this->connection()->insert('playlist_item', ['playlist_id' => $playlist, 'position' => $position, 'source' => 'fake', 'external_id' => $externalId]);
    }

    private static function id(int $n): string
    {
        return \sprintf('019ab0c0-3333-7000-8000-%012d', $n);
    }
}
