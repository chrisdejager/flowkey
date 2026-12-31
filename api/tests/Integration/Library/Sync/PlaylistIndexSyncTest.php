<?php

declare(strict_types=1);

namespace App\Tests\Integration\Library\Sync;

use App\Library\Application\Port\AudioFeatureProvider;
use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\RecordingLookup;
use App\Library\Application\Sync\AudioFeatureFill;
use App\Library\Application\Sync\PlaylistIndexSync;
use App\Library\Application\Sync\RecordingResolver;
use App\Library\Application\Sync\SyncReport;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;
use App\Shared\Domain\UserId;
use App\Library\Infrastructure\Dbal\DbalAudioFeatureStore;
use App\Library\Infrastructure\Dbal\DbalFoundOnStore;
use App\Library\Infrastructure\Dbal\DbalOtherEntryStore;
use App\Library\Infrastructure\Dbal\DbalPlaylistLock;
use App\Library\Infrastructure\Dbal\DbalLibraryOrderStore;
use App\Library\Infrastructure\Dbal\DbalLikedSongStore;
use App\Library\Infrastructure\Dbal\DbalRecordingStore;
use App\Shared\Infrastructure\DbalTransaction;
use App\Library\Infrastructure\Doctrine\DoctrinePlaylistRepository;
use App\Library\Infrastructure\Doctrine\DoctrineUnitOfWork;
use App\Library\Domain\Playlist\Playlist;
use App\Library\Domain\Playlist\PlaylistChanged;
use App\Library\Domain\Playlist\PlaylistRepository;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference as Reference;
use App\Library\Infrastructure\Fake\FakeAudioFeatureProvider;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeMusicSource;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeTrack;
use App\Library\Infrastructure\Fake\FakeSourceState;
use App\Library\Infrastructure\Fake\InMemoryFakeSourceStore;
use App\Tests\Support\TestUser;
use App\Tests\Integration\DatabaseTestCase;
use App\Tests\Support\FakeSource;
use App\Tests\Support\RecordingSleeper;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;

/** Sync 1 against the real test database, on the fake source in memory. */
final class PlaylistIndexSyncTest extends DatabaseTestCase
{
    private InMemoryFakeSourceStore $source;
    private TestHandler $sourceLog;
    private TestHandler $syncLog;
    private PlaylistIndexSync $sync;
    private RecordingSleeper $sleeper;
    private UserId $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = new InMemoryFakeSourceStore();
        $this->sourceLog = new TestHandler();
        $this->syncLog = new TestHandler();
        $this->sleeper = new RecordingSleeper();
        $this->sync = $this->sync(new FakeAudioFeatureProvider($this->source));
        $this->user = UserId::fromString(TestUser::ID);
    }

    #[Test]
    public function first_sync_indexes_playlists_items_and_liked_songs(): void
    {
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('set', 'Perjantaitanssit', true, 's1', FakeSource::items([['b', '2026-11-20T20:00:00+00:00'], ['a', null], ['b', '2026-11-20T20:05:00+00:00']])),
                new FakePlaylist('empty', 'Empty', false, 's2', []),
            ],
            [FakeSource::track('a', isrc: 'ZZ1', title: 'Warm Field'), FakeSource::track('b', title: 'Copper Wire')],
            FakeSource::items(['a'], '2025-03-20T10:00:00+00:00'),
        ));

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 2, changed: 0, unchanged: 0, likedSongs: 1, lookedUp: 2), $report);
        self::assertSame(
            [['Perjantaitanssit', 0, 'b', '2026-11-20 20:00:00+00'], ['Perjantaitanssit', 1, 'a', null], ['Perjantaitanssit', 2, 'b', '2026-11-20 20:05:00+00']],
            $this->connection()->fetchAllNumeric('SELECT p.name, i.position, i.external_id, i.added_at FROM playlist_item i JOIN playlist p ON p.id = i.playlist_id ORDER BY i.position'),
        );
        self::assertSame([['fake', 'a', '2025-03-20 10:00:00+00']], $this->connection()->fetchAllNumeric('SELECT source, external_id, added_at FROM liked_song'));
        self::assertSame(
            [['Copper Wire', '{"Ilse Dun"}', 200000, null, '2025-02-01', 'month'], ['Warm Field', '{"Ilse Dun"}', 200000, 'ZZ1', '2025-02-01', 'month']],
            $this->connection()->fetchAllNumeric('SELECT title, artists, duration_ms, isrc, release_date, release_precision FROM recording ORDER BY title'),
        );
    }

    #[Test]
    public function an_artist_name_with_a_comma_or_quote_stays_one_artist(): void
    {
        $this->source->save(new FakeSourceState([], [FakeSource::track('a', artist: 'Crosby, "Stills" & Nash')], FakeSource::items(['a'])));

        $this->sync->syncAll($this->user);

        self::assertSame(['["Crosby, \"Stills\" & Nash"]'], $this->connection()->fetchFirstColumn('SELECT array_to_json(artists) FROM recording'));
    }

    #[Test]
    public function unchanged_snapshot_is_not_fetched_again(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 0, changed: 0, unchanged: 1, likedSongs: 0, lookedUp: 0), $report);
        self::assertCount(1, array_filter($this->sourceLog->getRecords(), static fn ($record): bool => 'fake_source.items' === $record->message));
    }

    #[Test]
    public function every_read_keeps_each_playlist_s_place_in_her_library_also_of_the_unchanged_ones(): void
    {
        $this->source->save(new FakeSourceState([
            new FakePlaylist('b', 'B', true, 's1', []),
            new FakePlaylist('a', 'A', true, 's1', []),
            new FakePlaylist('c', 'C', true, 's1', []),
        ]));
        $this->sync->syncAll($this->user);
        self::assertSame([['b', 0], ['a', 1], ['c', 2]], $this->places());

        $this->source->save(new FakeSourceState([new FakePlaylist('c', 'C', true, 's1', []), new FakePlaylist('a', 'A', true, 's2', [])]));
        $this->sync->syncAll($this->user);

        // b left her library: it keeps its last place.
        self::assertSame([['c', 0], ['b', 0], ['a', 1]], $this->places());
    }

    /** @return list<array{string, int|null}> */
    private function places(): array
    {
        /** @var list<array{string, int|null}> */
        return $this->connection()->fetchAllNumeric('SELECT external_id, source_position FROM playlist ORDER BY source_position, external_id DESC');
    }

    #[Test]
    public function a_new_snapshot_replaces_the_items(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))],
            [FakeSource::track('a'), FakeSource::track('b'), FakeSource::track('c')]));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set 2', true, 's2', FakeSource::items(['c', 'a']))], $this->source->load()->tracks));

        $report = $this->sync->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 0, changed: 1, unchanged: 0, likedSongs: 0, lookedUp: 1), $report);
        self::assertSame([[0, 'c'], [1, 'a']], $this->connection()->fetchAllNumeric('SELECT position, external_id FROM playlist_item ORDER BY position'));
        self::assertSame(['Set 2'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist'));
    }

    #[Test]
    public function same_isrc_under_two_ids_is_one_recording(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['old']))],
            [FakeSource::track('new', isrc: 'ZZFK2510007'), FakeSource::track('old', isrc: 'ZZFK2510007'), FakeSource::track('other', isrc: 'ZZOTHER')],
            FakeSource::items(['new', 'other']),
        ));

        $this->sync->syncAll($this->user);

        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM recording'));
        self::assertSame(['new,old', 'other'], $this->connection()->fetchFirstColumn(
            "SELECT string_agg(external_id, ',' ORDER BY external_id) FROM source_reference GROUP BY recording_id ORDER BY 1",
        ));
    }

    #[Test]
    public function found_on_is_the_earliest_added_at_and_never_moves_later(): void
    {
        $tracks = [FakeSource::track('classic'), FakeSource::track('new')];
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('flowing_2023', 'Flowing 2023', true, 's1', FakeSource::items([['classic', '2023-04-10T10:00:00+00:00']])),
                new FakePlaylist('flowing_2026', 'Flowing 2026', true, 's2', FakeSource::items([['classic', '2026-02-14T10:00:00+00:00'], ['new', null]])),
            ],
            $tracks,
            FakeSource::items([['classic', '2023-06-01T10:00:00+00:00'], ['new', '2026-10-12T10:00:00+00:00']]),
        ));
        $this->sync->syncAll($this->user);
        self::assertSame(['2023-04-10 10:00:00+00', '2026-10-12 10:00:00+00'], $this->foundOn());

        // She removes the classic from Flowing 2023: the source forgets the early date, the index does not.
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('flowing_2023', 'Flowing 2023', true, 's3', []),
                new FakePlaylist('flowing_2026', 'Flowing 2026', true, 's2', FakeSource::items([['classic', '2026-02-14T10:00:00+00:00'], ['new', null]])),
            ],
            $tracks,
            FakeSource::items([['new', '2026-10-01T10:00:00+00:00']]),
        ));
        $this->sync->syncAll($this->user);

        self::assertSame(['2023-04-10 10:00:00+00', '2026-10-01 10:00:00+00'], $this->foundOn());
    }

    #[Test]
    public function audio_features_are_looked_up_once_and_not_found_is_stored(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['copper', 'half', 'unknown']))],
            [FakeSource::track('copper', '8A', 112.11), FakeSource::track('half', '8A', null), FakeSource::track('unknown', null, null)],
        ));

        self::assertSame(3, $this->sync->syncAll($this->user)->lookedUp);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's2', FakeSource::items(['unknown', 'copper']))], $this->source->load()->tracks));

        self::assertSame(0, $this->sync->syncAll($this->user)->lookedUp);
        self::assertSame(
            [['copper', 'found', '8A', '112.110', 'fake', 'fake'], ['half', 'found', '8A', null, 'fake', 'fake'], ['unknown', 'not_found', null, null, 'fake', 'fake']],
            $this->connection()->fetchAllNumeric(<<<'SQL'
                SELECT r.title, af.status, af.camelot_key, af.bpm, af.key_origin, af.bpm_origin
                FROM audio_features af JOIN recording r ON r.id = af.recording_id ORDER BY r.title
                SQL),
        );
    }

    #[Test]
    public function liked_songs_are_looked_up_first_in_batches(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b', 'c']))],
            [FakeSource::track('a'), FakeSource::track('b'), FakeSource::track('c')],
            FakeSource::items(['c']),
        ));
        $provider = new class implements AudioFeatureProvider {
            /** @var list<list<string>> */
            public array $batches = [];

            public function name(): string
            {
                return 'spy';
            }

            public function lookup(array $recordings): array
            {
                $this->batches[] = array_map(static fn (RecordingLookup $lookup): string => $lookup->reference->externalId, $recordings);

                return [];
            }
        };

        $this->sync($provider)->syncAll($this->user);

        self::assertCount(2, $provider->batches);
        self::assertSame('c', $provider->batches[0][0]);
        self::assertCount(2, $provider->batches[0]);
        self::assertCount(1, $provider->batches[1]);
        self::assertSame(['spy'], $this->connection()->fetchFirstColumn('SELECT DISTINCT key_origin FROM audio_features'));
    }

    #[Test]
    public function second_sync_changes_nothing(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))],
            [FakeSource::track('a', isrc: 'ZZ1'), FakeSource::track('b', null, null)],
            FakeSource::items(['a', 'b']),
        ));
        $this->sync->syncAll($this->user);
        $before = $this->everything();

        $this->sync->syncAll($this->user);

        self::assertSame($before, $this->everything());
    }

    #[Test]
    public function sync_one_reloads_only_that_playlist_when_its_snapshot_changed(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a'])), new FakePlaylist('other', 'Other', true, 's1', FakeSource::items(['a']))],
            [FakeSource::track('a'), FakeSource::track('b')],
            FakeSource::items(['a']),
        ));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set 2', false, 's2', FakeSource::items([['b', '2024-05-01T10:00:00+00:00'], 'a'])), new FakePlaylist('other', 'Other', true, 's2', [])],
            $this->source->load()->tracks,
            FakeSource::items(['b']),
        ));
        $this->sourceLog->clear();

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame(
            [['Other', 's1', 0, 'a'], ['Set', 's2', 0, 'b'], ['Set', 's2', 1, 'a']],
            $this->connection()->fetchAllNumeric('SELECT p.name, p.snapshot_id, i.position, i.external_id
                FROM playlist p JOIN playlist_item i ON i.playlist_id = p.id ORDER BY p.name, i.position'),
        );
        self::assertSame([[true, 2]], $this->connection()->fetchAllNumeric("SELECT editable, track_count FROM playlist WHERE name = 'Set'"),
            'name and editable stay until the next library read; the count is the items\'');
        self::assertSame([], array_values(array_filter($this->sourceLog->getRecords(), static fn ($record): bool => 'fake_source.playlists' === $record->message)),
            'one playlist is reloaded without listing them all');
        self::assertSame(['a'], $this->connection()->fetchFirstColumn('SELECT external_id FROM liked_song'), 'Liked songs are not synced');
        self::assertContains('2024-05-01 10:00:00+00', $this->foundOn(), 'found on from the reloaded items');
        self::assertSame(1, $this->connection()->fetchOne("SELECT count(*) FROM audio_features a JOIN source_reference r USING (recording_id) WHERE r.external_id = 'b'"),
            'a new track gets its key and BPM');
        self::assertSame([['playlist' => 'set', 'snapshot_changed' => true, 'items_changed' => true]], $this->reloads());
    }

    #[Test]
    public function sync_one_with_the_same_snapshot_and_items_changes_nothing(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))], [FakeSource::track('a'), FakeSource::track('b')]));
        $this->sync->syncAll($this->user);
        $before = $this->everything();

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame($before, $this->everything());
        self::assertSame([], $this->reloads());
    }

    #[Test]
    public function sync_one_reloads_a_changed_order_that_comes_with_the_old_snapshot(): void
    {
        // Spotify hands out a cached snapshot for up to a minute after a change (spike 2): the order tells.
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))], [FakeSource::track('a'), FakeSource::track('b')]));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['b', 'a']))], $this->source->load()->tracks));

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame(['b', 'a'], $this->connection()->fetchFirstColumn('SELECT external_id FROM playlist_item ORDER BY position'));
        self::assertSame([['playlist' => 'set', 'snapshot_changed' => false, 'items_changed' => true]], $this->reloads());
    }

    #[Test]
    public function sync_one_reloads_when_a_local_file_came_in_with_the_old_snapshot(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', [FakeItem::localFile('Intro.mp3'), new FakeItem('a')])],
            $this->source->load()->tracks));

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame([[true, 2, 1]], $this->connection()->fetchAllNumeric(
            'SELECT p.holds_other_entries, p.track_count, (SELECT count(*) FROM playlist_item i WHERE i.playlist_id = p.id) FROM playlist p'));
    }

    #[Test]
    public function sync_one_takes_over_a_new_snapshot_with_the_same_items(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's2', FakeSource::items(['a']))], $this->source->load()->tracks));

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame(['s2'], $this->connection()->fetchFirstColumn('SELECT snapshot_id FROM playlist'));
        self::assertSame([['playlist' => 'set', 'snapshot_changed' => true, 'items_changed' => false]], $this->reloads());
    }

    #[Test]
    public function sync_one_keeps_a_playlist_whose_items_stay_closed_as_it_is(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('followed', 'Deep Listening', false, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $closed = $this->sourceWithItems(static fn (): never => throw new ItemsNotReadable('closed'));
        $sync = $this->sync(new FakeAudioFeatureProvider($this->source), source: $closed);
        $sync->syncAll($this->user);
        $before = $this->everything();

        $sync->syncOne($this->indexed('followed'));

        self::assertSame($before, $this->everything());
    }

    #[Test]
    public function a_playlist_with_a_local_file_holds_other_entries_counted_in_its_track_count(): void
    {
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('set', 'Set', true, 's1', [new FakeItem('a'), FakeItem::localFile('Intro.mp3'), new FakeItem('b')]),
                new FakePlaylist('plain', 'Plain', true, 's1', FakeSource::items(['a'])),
            ],
            [FakeSource::track('a'), FakeSource::track('b')],
        ));

        $this->sync->syncAll($this->user);

        self::assertSame([['Plain', false, 1], ['Set', true, 3]], $this->connection()->fetchAllNumeric(
            'SELECT name, holds_other_entries, track_count FROM playlist ORDER BY name'));
        self::assertSame([[0, 'a'], [1, 'b']], $this->connection()->fetchAllNumeric(
            "SELECT i.position, i.external_id FROM playlist_item i JOIN playlist p ON p.id = i.playlist_id WHERE p.name = 'Set' ORDER BY i.position"));
        self::assertSame([['Set', 1, 'local_file', 'Intro.mp3']], $this->otherEntryRows());
    }

    /** @return iterable<string, array{list<FakeItem>}> */
    public static function otherEntriesChanged(): iterable
    {
        yield 'moved' => [[new FakeItem('a'), FakeItem::localFile('Intro.mp3', 'Someone'), new FakeItem('b')]];
        yield 'renamed' => [[FakeItem::localFile('Opening.mp3', 'Someone'), new FakeItem('a'), new FakeItem('b')]];
        yield 'by someone else' => [[FakeItem::localFile('Intro.mp3', 'Lune'), new FakeItem('a'), new FakeItem('b')]];
        yield 'of another kind' => [[FakeItem::episode('Intro.mp3', 'Someone'), new FakeItem('a'), new FakeItem('b')]];
        yield 'one more' => [[FakeItem::localFile('Intro.mp3', 'Someone'), new FakeItem('a'), new FakeItem('b'), FakeItem::unavailable()]];
        yield 'all gone' => [[new FakeItem('a'), new FakeItem('b')]];
    }

    /** @param list<FakeItem> $items */
    #[Test]
    #[DataProvider('otherEntriesChanged')]
    public function sync_one_reloads_when_only_the_other_entries_changed_with_the_old_snapshot(array $items): void
    {
        $tracks = [FakeSource::track('a'), FakeSource::track('b')];
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1',
            [FakeItem::localFile('Intro.mp3', 'Someone'), new FakeItem('a'), new FakeItem('b')])], $tracks));
        $this->sync->syncAll($this->user);
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', $items)], $tracks));

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame([['playlist' => 'set', 'snapshot_changed' => false, 'items_changed' => true]], $this->reloads());
        $expected = [];
        foreach ($items as $position => $item) {
            if (null !== $item->other) {
                $expected[] = ['Set', $position, $item->other->value, '' === $item->track ? null : $item->track, $item->by];
            }
        }
        self::assertSame($expected, $this->connection()->fetchAllNumeric(
            'SELECT p.name, o.position, o.kind, o.name, o.made_by FROM playlist_other_entry o JOIN playlist p ON p.id = o.playlist_id ORDER BY o.position'));
        self::assertSame([[[] !== $expected]], $this->connection()->fetchAllNumeric('SELECT holds_other_entries FROM playlist'));
    }

    #[Test]
    public function sync_one_leaves_a_playlist_with_the_same_tracks_and_other_entries_alone(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1',
            [FakeItem::localFile('Intro.mp3', 'Someone'), new FakeItem('a'), FakeItem::unavailable()])], [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame([], $this->reloads());
    }

    #[Test]
    public function sync_one_writes_the_rows_of_a_playlist_indexed_before_they_were_kept(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', [FakeItem::localFile('Intro.mp3'), new FakeItem('a')])],
            [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);
        $this->connection()->executeStatement('DELETE FROM playlist_other_entry');

        $this->sync->syncOne($this->indexed('set'));

        self::assertSame([['Set', 0, 'local_file', 'Intro.mp3']], $this->otherEntryRows());
    }

    /** @return list<list<mixed>> name, position, kind and name of every other entry */
    private function otherEntryRows(): array
    {
        return $this->connection()->fetchAllNumeric(
            'SELECT p.name, o.position, o.kind, o.name FROM playlist_other_entry o JOIN playlist p ON p.id = o.playlist_id ORDER BY p.name, o.position');
    }

    #[Test]
    public function ensure_current_passes_when_the_source_holds_the_index_s_items(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b', 'a']))], [FakeSource::track('a'), FakeSource::track('b')]));
        $this->sync->syncAll($this->user);
        // Another snapshot alone is no change: Spotify may hand out a cached one.
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's9', FakeSource::items(['a', 'b', 'a']))], $this->source->load()->tracks));
        $before = $this->everything();

        $this->sync->ensureCurrent($this->indexed('set'));

        self::assertSame($before, $this->everything());
        self::assertSame([], $this->sleeper->slept);
    }

    #[Test]
    public function ensure_current_reads_once_more_a_second_later_as_spotify_can_show_her_last_change_late(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))], [FakeSource::track('a'), FakeSource::track('b')]));
        $this->sync->syncAll($this->user);
        $before = $this->everything();
        $reads = 0;
        $late = $this->sourceWithItems(function (Reference $playlist, MusicSource $inner) use (&$reads): SourceItems {
            $items = $inner->items($playlist);

            return 1 === ++$reads ? new SourceItems(array_reverse($items->tracks), []) : $items;
        });

        $this->sync(new FakeAudioFeatureProvider($this->source), source: $late)->ensureCurrent($this->indexed('set'));

        self::assertSame([1], $this->sleeper->slept);
        self::assertSame(2, $reads);
        self::assertSame($before, $this->everything());
        self::assertSame([], $this->reloads());
        self::assertTrue($this->syncLog->hasInfoThatContains('index.source_was_late'));
    }

    /** @return iterable<string, array{list<FakeItem>}> */
    public static function changedInTheSource(): iterable
    {
        yield 'another order' => [[new FakeItem('b'), new FakeItem('a')]];
        yield 'a track less' => [[new FakeItem('a')]];
        yield 'a track more' => [[new FakeItem('a'), new FakeItem('b'), new FakeItem('a')]];
        yield 'a local file more' => [[new FakeItem('a'), new FakeItem('b'), FakeItem::localFile('Intro.mp3')]];
    }

    /** @param list<FakeItem> $items */
    #[Test]
    #[DataProvider('changedInTheSource')]
    public function ensure_current_reloads_a_playlist_changed_in_the_source_and_refuses(array $items): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b']))], [FakeSource::track('a'), FakeSource::track('b')]));
        $this->sync->syncAll($this->user);
        $playlist = $this->indexed('set');
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', $items)], $this->source->load()->tracks));

        try {
            $this->sync->ensureCurrent($playlist);
            self::fail('A changed playlist should be refused.');
        } catch (PlaylistChanged $changed) {
            self::assertSame(\sprintf('Playlist %s changed in the source; the index was reloaded.', $playlist->id()->toString()), $changed->getMessage());
        }
        self::assertSame([1], $this->sleeper->slept, 'one wait, then it is changed');

        $tracks = array_values(array_filter($items, static fn (FakeItem $item): bool => null === $item->other));
        self::assertSame(array_map(static fn (FakeItem $item): string => $item->track, $tracks),
            $this->connection()->fetchFirstColumn('SELECT external_id FROM playlist_item ORDER BY position'));
        self::assertSame([[\count($items) > \count($tracks), \count($items)]], $this->connection()->fetchAllNumeric('SELECT holds_other_entries, track_count FROM playlist'));
    }

    #[Test]
    public function ensure_current_refuses_a_playlist_whose_items_the_source_closed(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $this->sync->syncAll($this->user);
        $closed = $this->sourceWithItems(static fn (): never => throw new ItemsNotReadable('closed'));

        try {
            $this->sync(new FakeAudioFeatureProvider($this->source), source: $closed)->ensureCurrent($this->indexed('set'));
            self::fail('A playlist with closed items should be refused.');
        } catch (PlaylistChanged) {
        }

        self::assertSame([[false, 0]], $this->connection()->fetchAllNumeric(
            'SELECT p.items_known, (SELECT count(*) FROM playlist_item i WHERE i.playlist_id = p.id) FROM playlist p'));
    }

    #[Test]
    public function a_playlist_she_makes_while_the_read_is_on_it_keeps_the_id_her_screen_knows(): void
    {
        $this->source->save(new FakeSourceState([new FakePlaylist('made', 'Friday', true, 's0', []), new FakePlaylist('other', 'Other', true, 's1', [])]));
        $id = PlaylistId::fromString('0193a0f0-0000-7000-8000-00000000a009');
        // The read listed it before the index had it; by the time its items are in, CreatePlaylistHandler has saved it.
        $source = $this->sourceWithItems(function (Reference $playlist, MusicSource $inner) use ($id): SourceItems {
            if ('made' === $playlist->externalId) {
                new DoctrinePlaylistRepository($this->entityManager())->save(
                    Playlist::createdEmpty($id, $this->user, $playlist, new PlaylistName('Friday'), new SnapshotId('s0')));
            }

            return $inner->items($playlist);
        });

        $report = $this->sync(new FakeAudioFeatureProvider($this->source), source: $source)->syncAll($this->user);

        self::assertEquals(new SyncReport(added: 1, changed: 0, unchanged: 1, likedSongs: 0, lookedUp: 0), $report);
        self::assertSame($id->toString(), $this->indexed('made')->id()->toString());
        self::assertSame([['made', 0], ['other', 1]], $this->places(), 'it has its place in her library');
    }

    #[Test]
    public function each_playlist_logs_its_progress(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('a', 'First', true, 's1', FakeSource::items(['x'])), new FakePlaylist('b', 'Second', true, 's1', [])],
            [FakeSource::track('x')],
        ));
        $this->sync->syncAll($this->user);
        $this->sync->syncAll($this->user);

        $synced = array_values(array_filter($this->syncLog->getRecords(), static fn ($record): bool => 'index.playlist_synced' === $record->message));
        self::assertSame(
            [['a', 1, 2, 'added'], ['b', 2, 2, 'added'], ['a', 1, 2, 'unchanged'], ['b', 2, 2, 'unchanged']],
            array_map(static fn ($record): array => [$record->context['playlist'], $record->context['n'], $record->context['total'], $record->context['outcome']], $synced),
        );
        self::assertStringNotContainsString('First', json_encode(array_map(static fn ($record): array => $record->context, $synced), \JSON_THROW_ON_ERROR),
            'her playlist titles stay out of the logs');
        self::assertIsInt($synced[0]->context['ms']);
    }

    #[Test]
    public function a_run_that_fails_halfway_keeps_the_finished_playlists_and_the_next_run_completes_it(): void
    {
        $this->source->save(new FakeSourceState(
            [
                new FakePlaylist('one', 'One', true, 's1', FakeSource::items([['a', '2026-01-01T10:00:00+00:00']])),
                new FakePlaylist('two', 'Two', true, 's1', FakeSource::items([['b', '2026-02-01T10:00:00+00:00']])),
            ],
            [FakeSource::track('a'), FakeSource::track('b')],
        ));
        $doctrine = new DoctrinePlaylistRepository($this->entityManager());
        // The save of the second playlist fails after its recording, its reference and its found on were written.
        $failing = new class($doctrine) implements PlaylistRepository {
            public function __construct(private readonly PlaylistRepository $inner)
            {
            }

            public function nextId(): PlaylistId
            {
                return $this->inner->nextId();
            }

            public function get(UserId $user, PlaylistId $id): Playlist
            {
                return $this->inner->get($user, $id);
            }

            public function find(UserId $user, PlaylistId $id): ?Playlist
            {
                return $this->inner->find($user, $id);
            }

            public function byReference(UserId $user, Reference $reference): ?Playlist
            {
                return $this->inner->byReference($user, $reference);
            }

            public function save(Playlist $playlist): void
            {
                if ('Two' === $playlist->name()) {
                    throw new \DomainException('disk full');
                }
                $this->inner->save($playlist);
            }
        };

        try {
            $this->sync(new FakeAudioFeatureProvider($this->source), $failing)->syncAll($this->user);
            self::fail('The second playlist should have failed.');
        } catch (\DomainException $failure) {
            self::assertSame('disk full', $failure->getMessage());
        }

        self::assertSame(['One'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist'));
        self::assertSame(['a'], $this->connection()->fetchFirstColumn('SELECT title FROM recording'));
        self::assertSame(['a'], $this->connection()->fetchFirstColumn('SELECT external_id FROM source_reference'));
        self::assertSame(['2026-01-01 10:00:00+00'], $this->foundOn());

        $report = $this->sync->syncAll($this->user);

        self::assertSame(1, $report->added);
        self::assertSame(1, $report->unchanged);
        self::assertSame(['One', 'Two'], $this->connection()->fetchFirstColumn('SELECT name FROM playlist ORDER BY name'));
        self::assertSame(['2026-01-01 10:00:00+00', '2026-02-01 10:00:00+00'], $this->foundOn());
    }

    #[Test]
    public function the_sync_does_not_keep_the_playlists_it_loaded(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('a', 'A', true, 's1', FakeSource::items(['x'])), new FakePlaylist('b', 'B', true, 's1', FakeSource::items(['x']))],
            [FakeSource::track('x')],
        ));
        $this->sync->syncAll($this->user);
        $this->sync->syncAll($this->user);

        self::assertSame(0, $this->entityManager()->getUnitOfWork()->size());
    }

    #[Test]
    public function a_track_twice_or_two_ids_with_one_isrc_in_one_playlist_are_one_recording(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a', 'b', 'a', 'c']))],
            [FakeSource::track('a', isrc: 'ZZ1'), FakeSource::track('b', isrc: 'ZZ1'), FakeSource::track('c')],
        ));

        $this->sync->syncAll($this->user);

        self::assertSame(2, $this->connection()->fetchOne('SELECT count(*) FROM recording'));
        self::assertSame(3, $this->connection()->fetchOne('SELECT count(*) FROM source_reference'));
        self::assertSame(4, $this->connection()->fetchOne('SELECT count(*) FROM playlist_item'));
    }

    #[Test]
    public function a_playlist_whose_items_the_source_keeps_closed_is_indexed_with_its_items_not_known(): void
    {
        $this->source->save(new FakeSourceState(
            [new FakePlaylist('followed', 'Deep Listening', false, 's1', FakeSource::items(['a', 'b'])), new FakePlaylist('set', 'Set', true, 's2', FakeSource::items(['a']))],
            [FakeSource::track('a'), FakeSource::track('b')],
        ));
        $closed = $this->sourceWithItems(fn (Reference $playlist, MusicSource $fake): SourceItems => 'followed' === $playlist->externalId
            ? throw new ItemsNotReadable('closed') : $fake->items($playlist));

        $this->sync(new FakeAudioFeatureProvider($this->source), source: $closed)->syncAll($this->user);

        self::assertSame([['Deep Listening', false, 2, 0], ['Set', true, 1, 1]], $this->connection()->fetchAllNumeric(
            'SELECT p.name, p.items_known, p.track_count, (SELECT count(*) FROM playlist_item i WHERE i.playlist_id = p.id) FROM playlist p ORDER BY p.name'));
    }

    #[Test]
    public function the_source_is_read_before_the_playlists_transaction_opens(): void
    {
        // A call to Spotify may refresh her token, which must commit on its own (AccessTokens), never with a playlist.
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items(['a']))], [FakeSource::track('a')]));
        $inTransaction = [];
        $source = $this->sourceWithItems(function (Reference $playlist, MusicSource $fake) use (&$inTransaction): SourceItems {
            $inTransaction[] = $this->connection()->isTransactionActive();

            return $fake->items($playlist);
        });

        $this->sync(new FakeAudioFeatureProvider($this->source), source: $source)->syncAll($this->user);

        self::assertSame([false], $inTransaction);
        self::assertSame(1, $this->connection()->fetchOne('SELECT count(*) FROM playlist_item'));
    }

    #[Test]
    public function more_liked_songs_than_one_statement_holds_are_all_stored(): void
    {
        $ids = array_map(static fn (int $n): string => 't'.$n, range(1, 1200));
        $this->source->save(new FakeSourceState([], array_map(static fn (string $id): FakeTrack => FakeSource::track($id), $ids), FakeSource::items($ids)));

        $report = $this->sync->syncAll($this->user);

        self::assertSame(1200, $report->likedSongs);
        self::assertSame(1200, $this->connection()->fetchOne('SELECT count(*) FROM liked_song'));
        self::assertSame(1200, $this->connection()->fetchOne('SELECT count(*) FROM found_on'));
    }

    #[Test]
    public function the_key_and_bpm_of_more_recordings_than_a_page_holds_are_all_looked_up(): void
    {
        $ids = array_map(static fn (int $n): string => 't'.$n, range(1, 100));
        $this->source->save(new FakeSourceState([new FakePlaylist('set', 'Set', true, 's1', FakeSource::items($ids))], array_map(static fn (string $id): FakeTrack => FakeSource::track($id), $ids)));

        self::assertSame(100, $this->sync->syncAll($this->user)->lookedUp);
        self::assertSame(100, $this->connection()->fetchOne("SELECT count(*) FROM audio_features WHERE status = 'found'"));
    }

    /** @param \Closure(Reference, MusicSource): SourceItems $items the items as this test wants them, given the fake */
    private function sourceWithItems(\Closure $items): MusicSource
    {
        return new readonly class(new FakeMusicSource($this->source, new Logger('test', [$this->sourceLog])), $items) implements MusicSource {
            /** @param \Closure(Reference, MusicSource): SourceItems $items */
            public function __construct(private MusicSource $inner, private \Closure $items)
            {
            }

            public function playlistPage(int $offset): SourcePlaylistPage
            {
                return $this->inner->playlistPage($offset);
            }

            public function items(Reference $playlist): SourceItems
            {
                return ($this->items)($playlist, $this->inner);
            }

            public function likedSongs(): array
            {
                return $this->inner->likedSongs();
            }

            public function snapshotOf(Reference $playlist): SnapshotId
            {
                return $this->inner->snapshotOf($playlist);
            }

            public function create(PlaylistName $name): CreatedPlaylist
            {
                throw new \LogicException('Not in this test.');
            }

            public function insert(Reference $playlist, Position $at, TrackReference $track): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function remove(Reference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }

            public function move(Reference $playlist, Position $from, Position $to): SnapshotId
            {
                throw new \LogicException('Not in this test.');
            }
        };
    }

    private function sync(AudioFeatureProvider $provider, ?PlaylistRepository $playlists = null, ?MusicSource $source = null): PlaylistIndexSync
    {
        $connection = $this->connection();

        return new PlaylistIndexSync(
            $source ?? new FakeMusicSource($this->source, new Logger('test', [$this->sourceLog])),
            $playlists ?? new DoctrinePlaylistRepository($this->entityManager()),
            new RecordingResolver(new DbalRecordingStore($connection)),
            new DbalLikedSongStore($connection),
            new DbalFoundOnStore($connection),
            new DbalOtherEntryStore($connection),
            new DbalLibraryOrderStore($connection),
            new AudioFeatureFill($provider, new DbalAudioFeatureStore($connection), 2),
            new DbalTransaction($connection),
            new DoctrineUnitOfWork($this->entityManager()),
            new Logger('sync', [$this->syncLog]),
            new MockClock(),
            $this->sleeper,
            new DbalPlaylistLock($connection),
        );
    }

    private function indexed(string $externalId): Playlist
    {
        $playlist = new DoctrinePlaylistRepository($this->entityManager())->byReference($this->user, new Reference(Source::Fake, $externalId));
        self::assertNotNull($playlist);

        return $playlist;
    }

    /** @return list<array<array-key, mixed>> the context of every index.playlist_reloaded line */
    private function reloads(): array
    {
        return array_values(array_map(static fn ($record): array => $record->context,
            array_filter($this->syncLog->getRecords(), static fn ($record): bool => 'index.playlist_reloaded' === $record->message)));
    }

    /** @return list<string> */
    private function foundOn(): array
    {
        /** @var list<string> */
        return $this->connection()->fetchFirstColumn('SELECT found_on FROM found_on ORDER BY found_on');
    }

    /** @return array<string, mixed> every row the sync writes */
    private function everything(): array
    {
        $rows = [];
        foreach (['playlist', 'playlist_item', 'recording', 'source_reference', 'liked_song', 'found_on', 'audio_features'] as $table) {
            $rows[$table] = $this->connection()->fetchAllAssociative("SELECT * FROM {$table} ORDER BY 1, 2");
        }

        return $rows;
    }
}
