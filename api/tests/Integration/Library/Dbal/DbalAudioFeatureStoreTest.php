<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Port\AudioSourceUnavailable;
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
    public function the_missing_recordings_of_every_user_s_pool_come_once_the_latest_added_first_then_by_id(): void
    {
        $this->givenTwoDjsWithAPlaylistEach();
        $this->recording(1, 'undated');
        $this->recording(2, 'undated-liked');
        $this->recording(3, 'liked-long-ago', isrc: 'ISRC3');
        $this->recording(4, 'their-liked');
        $this->recording(5, 'looked-up');
        $this->recording(6, 'nowhere');
        $this->recording(7, 'theirs');
        $this->recording(8, 'listed-twice');
        $this->recording(9, 'liked-lately');
        $this->recording(10, 'same-moment');
        $this->liked(TestUser::ID, 'undated-liked', null);
        $this->liked(TestUser::ID, 'liked-long-ago', '2019-05-01T20:00:00+00:00');
        $this->liked(TestUser::ID, 'liked-lately', '2026-11-01T20:00:00+00:00');
        $this->liked(self::OTHER_USER, 'their-liked', '2026-10-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 0, 'same-moment', '2026-09-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 1, 'listed-twice', '2020-01-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 2, 'listed-twice', '2026-09-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 3, 'looked-up', '2026-12-28T20:00:00+00:00');
        $this->item(self::PLAYLIST, 4, 'undated');
        $this->item(self::THEIR_PLAYLIST, 0, 'liked-long-ago', '2026-12-20T20:00:00+00:00');
        $this->item(self::THEIR_PLAYLIST, 1, 'theirs', '2025-01-01T20:00:00+00:00');
        $this->connection()->insert('audio_features', ['recording_id' => self::id(5), 'status' => 'not_found', 'key_origin' => 'fake', 'bpm_origin' => 'fake', 'fetched_at' => '2026-01-01T00:00:00+00:00']);
        $store = new DbalAudioFeatureStore($this->connection());

        $missing = $store->missing(20);

        self::assertSame(['liked-long-ago', 'liked-lately', 'their-liked', 'listed-twice', 'same-moment', 'theirs', 'undated', 'undated-liked'], self::references($missing));
        self::assertSame([self::id(3), 'ISRC3', 'Title 3', ['Ilse Dun', 'Kay'], 200_003], [$missing[0]->recording->toString(), $missing[0]->isrc, $missing[0]->title, $missing[0]->artists, $missing[0]->durationMs]);
        self::assertSame(['liked-long-ago', 'liked-lately'], self::references($store->missing(2)));
    }

    #[Test]
    public function a_missing_recording_under_several_references_comes_with_the_latest_added_one(): void
    {
        $this->givenTwoDjsWithAPlaylistEach();
        $this->recording(1, 'a-undated', ['b-liked-before', 'c-latest']);
        $this->recording(2, 'e-same-moment', ['d-same-moment']);
        $this->item(self::PLAYLIST, 0, 'a-undated');
        $this->liked(TestUser::ID, 'b-liked-before', '2026-01-01T20:00:00+00:00');
        $this->item(self::THEIR_PLAYLIST, 0, 'c-latest', '2026-03-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 1, 'e-same-moment', '2026-02-01T20:00:00+00:00');
        $this->item(self::PLAYLIST, 2, 'd-same-moment', '2026-02-01T20:00:00+00:00');

        self::assertSame(['c-latest', 'd-same-moment'], self::references(new DbalAudioFeatureStore($this->connection())->missing(20)));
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
        $store->save(new LookupAnswer([], [], new AudioSourceUnavailable('first', true, new \DateTimeImmutable('+1 minute'))), new \DateTimeImmutable());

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

    private function givenTwoDjsWithAPlaylistEach(): void
    {
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->insertPlaylist(self::PLAYLIST, TestUser::ID);
        $this->insertPlaylist(self::THEIR_PLAYLIST, self::OTHER_USER);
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

    private function item(string $playlist, int $position, string $externalId, ?string $addedAt = null): void
    {
        $this->connection()->insert('playlist_item', ['playlist_id' => $playlist, 'position' => $position, 'source' => 'fake', 'external_id' => $externalId, 'added_at' => $addedAt]);
    }

    private function liked(string $user, string $externalId, ?string $addedAt): void
    {
        $this->connection()->insert('liked_song', ['user_id' => $user, 'source' => 'fake', 'external_id' => $externalId, 'added_at' => $addedAt]);
    }

    /**
     * @param list<RecordingLookup> $lookups
     *
     * @return list<string>
     */
    private static function references(array $lookups): array
    {
        return array_map(static fn (RecordingLookup $lookup): string => $lookup->reference->externalId, $lookups);
    }

    private static function id(int $n): string
    {
        return \sprintf('019ab0c0-3333-7000-8000-%012d', $n);
    }
}
