<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Dbal;

use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Domain\Bpm;
use App\Library\Domain\BpmFactor;
use App\Library\Domain\CamelotKey;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\LabelId;
use App\Library\Domain\Matching\Candidate;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\RecordingId;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\Query\DbalSuggestionCandidates;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\FakeSourceStore;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\Worker;
use PHPUnit\Framework\Attributes\Test;

/** The SQL pre-filter of the suggestions, on an index synced from the fake source. */
final class SuggestionCandidatesTest extends DatabaseTestCase
{
    private UserId $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = UserId::fromString(TestUser::ID);
    }

    #[Test]
    public function only_the_pool_in_the_key_set_and_bpm_window(): void
    {
        $source = $this->given(
            ['selected'],
            [
                FakeSource::track('selected', '8A', 110.0),
                FakeSource::track('8A-low', '8A', 100.0), FakeSource::track('7A-high', '7A', 120.0), FakeSource::track('9A', '9A', 111.0),
                FakeSource::track('8B', '8B', 109.0), FakeSource::track('too-slow', '8A', 99.99), FakeSource::track('too-fast', '9A', 120.01),
                FakeSource::track('6A', '6A', 110.0), FakeSource::track('10A', '10A', 110.0), FakeSource::track('7B', '7B', 110.0),
            ],
            ['selected', '8A-low', '7A-high', '9A', '8B', 'too-slow', 'too-fast', '6A', '10A', '7B'],
        );

        self::assertEqualsCanonicalizing(['8A-low', '7A-high', '9A', '8B'], $this->found($source));
    }

    #[Test]
    public function a_track_in_none_of_the_djs_playlists_nor_liked_is_not_in_the_pool_but_one_in_any_playlist_is(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('in-nothing', '8A', 110.0), FakeSource::track('in-playlist', '8A', 110.0),
            FakeSource::track('in-followed', '8A', 110.0), FakeSource::track('liked-only', '8A', 110.0),
        ], ['liked-only'], otherPlaylist: ['in-playlist'], followed: ['in-followed']);

        self::assertEqualsCanonicalizing(['in-playlist', 'in-followed', 'liked-only'], $this->found($source));
    }

    #[Test]
    public function a_recording_in_the_pool_under_several_references_comes_once_liked_first_then_the_latest_added(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('plain', '8A', 112.0, isrc: 'ZZ1'), FakeSource::track('liked', '8A', 112.0, isrc: 'ZZ1'),
            FakeSource::track('x', '8A', 113.0, isrc: 'ZZ2'), FakeSource::track('y', '8A', 113.0, isrc: 'ZZ2'),
        ], [['liked', '2020-01-01T00:00:00+00:00']], otherPlaylist: ['plain', 'x'], more: ['later' => [['y', '2026-06-01T00:00:00+00:00']]]);

        self::assertEqualsCanonicalizing(['liked', 'y'], $this->found($source), 'liked beats a later playlist add; else the latest add');
    }

    #[Test]
    public function a_candidate_holds_what_the_suggestion_shows(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            new FakeTrack('copper', 'Copper Wire', ['Nordvik Collective'], 218000, 'ZZFK2110005', '2021-11', '8A', 112.11),
        ], [['copper', '2023-01-15T20:00:00+00:00'], 'selected']);

        $candidates = $this->candidates($source);

        self::assertCount(1, $candidates);
        $recording = $this->connection()->fetchOne("SELECT recording_id FROM source_reference WHERE external_id = 'copper'");
        self::assertIsString($recording);
        self::assertEquals(new Candidate(RecordingId::fromString($recording), new TrackReference(Source::Fake, 'copper'), 'Copper Wire', ['Nordvik Collective'],
            CamelotKey::fromString('8A'), new Bpm(112.11), new \DateTimeImmutable('2023-01-15T20:00:00+00:00'), ReleaseDate::fromSourceString('2021-11'), 218000), $candidates[0]);
    }

    #[Test]
    public function the_djs_bpm_correction_counts_for_the_window_and_the_candidate(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('half-time', '8A', 55.5), FakeSource::track('double-time', '8A', 219.0), FakeSource::track('halved-out', '8A', 110.0),
        ], ['half-time', 'double-time', 'halved-out']);
        $this->correct('half-time', 2.0);
        $this->correct('double-time', 0.5);
        $this->correct('halved-out', 0.5);

        $candidates = $this->candidates($source);

        self::assertEqualsCanonicalizing(['half-time' => 111.0, 'double-time' => 109.5],
            array_column(array_map(static fn (Candidate $c): array => [$c->reference->externalId, $c->bpm->value], $candidates), 1, 0));
        self::assertEqualsCanonicalizing([BpmFactor::Double, BpmFactor::Half], array_map(static fn (Candidate $c): ?BpmFactor => $c->bpmCorrection, $candidates));
    }

    #[Test]
    public function a_bpm_correction_of_someone_else_does_not_count(): void
    {
        $source = $this->given(['selected'], [FakeSource::track('selected', '8A', 110.0), FakeSource::track('half-time', '8A', 55.5),
            FakeSource::track('k', '8A', 111.0)], ['half-time', 'k']);
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->correct('half-time', 2.0, self::OTHER_USER);
        $this->correct('k', 2.0, self::OTHER_USER);

        $candidates = $this->candidates($source);

        self::assertSame(['k'], $this->found($source));
        self::assertSame([111.0, null], [$candidates[0]->bpm->value, $candidates[0]->bpmCorrection]);
    }

    #[Test]
    public function excludes_recordings_already_in_the_source_playlist_also_under_another_id(): void
    {
        $source = $this->given(['selected', 'old-id'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('old-id', '8A', 112.0, isrc: 'ZZFK2510007'),
            FakeSource::track('new-id', '8A', 112.0, isrc: 'ZZFK2510007'),
            FakeSource::track('other', '8A', 112.0),
        ], ['new-id', 'selected', 'other']);

        self::assertSame(['other'], $this->found($source));
    }

    #[Test]
    public function excludes_recordings_without_key_or_bpm(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('no-bpm', '8A', null), FakeSource::track('no-key', null, 110.0), FakeSource::track('neither', null, null),
            FakeSource::track('both', '8A', 110.0),
        ], ['no-bpm', 'no-key', 'neither', 'both']);

        self::assertSame(['both'], $this->found($source));
    }

    #[Test]
    public function a_recording_liked_under_two_ids_comes_once_with_the_one_liked_last(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('first', '8A', 112.0, isrc: 'ZZ1'),
            FakeSource::track('second', '8A', 112.0, isrc: 'ZZ1'),
        ], [['first', '2025-01-01T00:00:00+00:00'], ['second', '2026-01-01T00:00:00+00:00']]);

        self::assertSame(['second'], $this->found($source));
    }

    #[Test]
    public function collects_labels_over_all_linked_playlists(): void
    {
        $source = $this->given(['selected'], [
            FakeSource::track('selected', '8A', 110.0),
            FakeSource::track('k', '8A', 111.0), FakeSource::track('g', '8A', 111.0), FakeSource::track('f', '8A', 111.0),
            FakeSource::track('old-id', '8A', 112.0, isrc: 'ZZ1'), FakeSource::track('new-id', '8A', 112.0, isrc: 'ZZ1'),
        ], ['k', 'g', 'f', 'new-id'], more: [
            'flowing_2025' => ['k', 'g', 'old-id'], 'flowing_2026' => ['g'], 'lyrisch_2026' => ['g'],
        ]);
        $this->label('019ab0c0-2222-7000-8000-000000000002', 'Lyrisch', 1, ['lyrisch_2026']);
        $this->label('019ab0c0-2222-7000-8000-000000000001', 'Flowing', 0, ['flowing_2025', 'flowing_2026']);

        $labels = [];
        foreach ($this->candidates($source) as $candidate) {
            $labels[$candidate->reference->externalId] = array_map(static fn (LabelTag $tag): string => $tag->name, $candidate->labels);
        }
        ksort($labels);

        self::assertSame(['f' => [], 'g' => ['Flowing', 'Lyrisch'], 'k' => ['Flowing'], 'new-id' => ['Flowing']], $labels, 'by label order, once each, also under another id of the recording');
        $flowing = array_values(array_filter($this->candidates($source), static fn (Candidate $c): bool => 'k' === $c->reference->externalId))[0]->labels[0];
        self::assertEquals(new LabelTag(LabelId::fromString('019ab0c0-2222-7000-8000-000000000001'), 'Flowing'), $flowing);
    }

    #[Test]
    public function a_label_of_someone_else_is_not_shown(): void
    {
        $source = $this->given(['selected'], [FakeSource::track('selected', '8A', 110.0), FakeSource::track('k', '8A', 111.0)], ['k'], more: ['flowing_2025' => ['k']]);
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        $this->label('019ab0c0-2222-7000-8000-000000000001', 'Flowing', 0, ['flowing_2025'], self::OTHER_USER);

        self::assertSame([], $this->candidates($source)[0]->labels);
    }

    #[Test]
    public function what_only_someone_else_has_liked_or_put_in_a_playlist_is_not_in_the_djs_pool(): void
    {
        $source = $this->given(['selected'], [FakeSource::track('selected', '8A', 110.0), FakeSource::track('mine', '8A', 111.0)], ['mine']);
        $connection = $this->connection();
        $connection->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);
        foreach (['theirs-liked', 'theirs-listed'] as $n => $externalId) {
            $recording = \sprintf('019ab0c0-3333-7000-8000-00000000000%d', $n);
            $connection->insert('recording', ['id' => $recording, 'title' => $externalId, 'artists' => '{x}', 'duration_ms' => 1]);
            $connection->insert('source_reference', ['source' => 'fake', 'external_id' => $externalId, 'recording_id' => $recording]);
            $connection->insert('audio_features', ['recording_id' => $recording, 'status' => 'found', 'camelot_key' => '8A', 'key_origin' => 'fake', 'bpm' => 111, 'bpm_origin' => 'fake', 'fetched_at' => '2026-01-01T00:00:00+00:00']);
        }
        $connection->insert('liked_song', ['user_id' => self::OTHER_USER, 'source' => 'fake', 'external_id' => 'theirs-liked']);
        $connection->insert('playlist', ['id' => '019ab0c0-4444-7000-8000-000000000001', 'user_id' => self::OTHER_USER, 'source' => 'fake', 'external_id' => 'theirs',
            'name' => 'Theirs', 'snapshot_id' => 's1', 'editable' => 1, 'items_known' => 1, 'track_count' => 1]);
        $connection->insert('playlist_item', ['playlist_id' => '019ab0c0-4444-7000-8000-000000000001', 'position' => 0, 'source' => 'fake', 'external_id' => 'theirs-listed']);

        self::assertSame(['mine'], $this->found($source));
    }

    #[Test]
    public function only_for_the_djs_own_playlist(): void
    {
        $source = $this->given(['selected'], [FakeSource::track('selected', '8A', 110.0), FakeSource::track('a', '8A', 110.0)], ['a']);
        $this->connection()->insert('app_user', ['id' => self::OTHER_USER, 'display_name' => 'Other DJ']);

        self::assertSame([], new DbalSuggestionCandidates($this->connection())->find(UserId::fromString(self::OTHER_USER), $source,
            CamelotKey::fromString('8A')->neighbours(), new Bpm(110.0)->window()));
    }

    /**
     * Syncs a source with the source playlist "set" and the DJ's Liked songs, and returns the id of "set".
     *
     * @param list<string>                            $set
     * @param list<FakeTrack>                         $tracks
     * @param list<string|array{string, string|null}> $liked
     * @param list<string>                            $otherPlaylist
     * @param array<string, list<string|array{string, string|null}>> $more more playlists by id (their name is the id)
     * @param list<string>                            $followed    a followed playlist, read-only
     */
    private function given(array $set, array $tracks, array $liked, array $otherPlaylist = [], array $more = [], array $followed = []): PlaylistId
    {
        $store = self::getContainer()->get(FakeSourceStore::class);
        $sync = self::getContainer()->get(PlaylistIndexSync::class);
        self::assertInstanceOf(FakeSourceStore::class, $store);
        self::assertInstanceOf(PlaylistIndexSync::class, $sync);
        $store->save(new FakeSourceState(
            [
                new FakePlaylist('set', 'Set', true, 's1', FakeSource::items($set)),
                new FakePlaylist('other', 'Other', true, 's2', FakeSource::items($otherPlaylist)),
                new FakePlaylist('followed', 'Followed', false, 's4', FakeSource::items($followed)),
                ...array_map(static fn (string $id, array $items): FakePlaylist => new FakePlaylist($id, $id, true, 's3', FakeSource::items($items)), array_keys($more), $more),
            ],
            $tracks,
            FakeSource::items($liked),
        ));
        $sync->syncAll($this->user);
        Worker::run(self::getContainer());

        $id = $this->connection()->fetchOne("SELECT id FROM playlist WHERE external_id = 'set'");
        self::assertIsString($id);

        return PlaylistId::fromString($id);
    }

    /** @param list<string> $playlists the external ids of the playlists that feed it */
    private function label(string $id, string $name, int $sortOrder, array $playlists, string $user = TestUser::ID): void
    {
        $this->connection()->insert('label', ['id' => $id, 'user_id' => $user, 'name' => $name, 'sort_order' => $sortOrder]);
        foreach ($playlists as $playlist) {
            $this->connection()->executeStatement('INSERT INTO label_playlist (label_id, playlist_id) SELECT :label, id FROM playlist WHERE external_id = :external',
                ['label' => $id, 'external' => $playlist]);
        }
    }

    private function correct(string $externalId, float $factor, string $user = TestUser::ID): void
    {
        $this->connection()->executeStatement('INSERT INTO bpm_correction (user_id, recording_id, factor) SELECT :user, recording_id, :factor FROM source_reference WHERE external_id = :external',
            ['user' => $user, 'factor' => $factor, 'external' => $externalId]);
    }

    /** @return list<Candidate> for a selected track at 8A, 110 BPM */
    private function candidates(PlaylistId $source): array
    {
        return new DbalSuggestionCandidates($this->connection())->find($this->user, $source, CamelotKey::fromString('8A')->neighbours(), new Bpm(110.0)->window());
    }

    /** @return list<string> the references of the candidates, by recording id */
    private function found(PlaylistId $source): array
    {
        return array_map(static fn (Candidate $candidate): string => $candidate->reference->externalId, $this->candidates($source));
    }
}
