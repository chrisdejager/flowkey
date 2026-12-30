<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakePlaylist;
use App\Library\Infrastructure\Fake\FakeTrack;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExportifyImporterTest extends TestCase
{
    /** The fictional sample in the real Exportify format, next to api/ (mounted at /fixtures in the php container). */
    private const string SAMPLE = __DIR__.'/../../../../../../fixtures/exportify-sample';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/exportify-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        rmdir($this->directory);
    }

    #[Test]
    public function reads_every_playlist_from_the_manifest_in_row_order(): void
    {
        $state = new ExportifyImporter()->import(self::SAMPLE);

        self::assertSame(
            [
                ['flowing_2023', 'Flowing 2023', true, 2],
                ['flowing_2025', 'Flowing 2025', true, 4],
                ['flowing_2026', 'Flowing 2026', true, 4],
                ['staccato_2025', 'Staccato 2025', true, 3],
                ['staccato_2026', 'Staccato 2026', true, 3],
                ['chaos_2026', 'Chaos 2026', true, 4],
                ['lyrisch_2026', 'Lyrisch 2026', true, 3],
                ['stilte_2026', 'Stilte 2026', true, 3],
                ['perjantaitanssit_12_9_2025', 'Perjantaitanssit 12.9.2025', true, 22],
                ['perjantaitanssit_6_3_2026', 'Perjantaitanssit 6.3.2026', true, 10],
                ['perjantaitanssit_21_11_2026', 'Perjantaitanssit 21.11.2026', true, 7],
                ['afterglow_favourites', 'Afterglow favourites', false, 4],
            ],
            array_map(static fn (FakePlaylist $p): array => [$p->id, $p->name, $p->editable, \count($p->items)], $state->playlists),
        );
    }

    #[Test]
    public function tracks_are_the_ids_of_the_track_uris_in_row_order(): void
    {
        $state = new ExportifyImporter()->import(self::SAMPLE);

        self::assertEquals(
            [new FakeItem('D05pOY0HrKe1ljoPJgKhHr', '2025-03-21T20:25:09+00:00'), new FakeItem('MuUmNc6IP2LmirzTLh6zFL', '2025-07-05T20:16:05+00:00')],
            \array_slice($state->playlists[1]->items, 0, 2),
        );
    }

    #[Test]
    public function the_snapshot_is_a_hash_of_the_tracks_so_the_same_export_gives_the_same_state(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'true', ['spotify:track:t1', 'spotify:track:t2']);
        $this->givenPlaylist('b.csv', 'B', 'true', ['spotify:track:t2', 'spotify:track:t1']);

        [$a, $b] = new ExportifyImporter()->import($this->directory)->playlists;

        self::assertSame(substr(hash('sha256', "t1\nt2"), 0, 16), $a->snapshot);
        self::assertNotSame($a->snapshot, $b->snapshot);
        self::assertEquals(new ExportifyImporter()->import($this->directory), new ExportifyImporter()->import($this->directory));
    }

    #[Test]
    public function liked_songs_file_becomes_liked_songs(): void
    {
        $this->givenPlaylist('liked_songs.csv', 'Liked Songs', 'true', ['spotify:track:t1', 'spotify:track:t2']);
        $this->givenPlaylist('a.csv', 'A', 'false', []);

        $state = new ExportifyImporter()->import($this->directory);

        self::assertEquals([new FakePlaylist('a', 'A', false, substr(hash('sha256', ''), 0, 16), [])], $state->playlists);
        self::assertEquals([new FakeItem('t1', '2026-01-02T03:04:05+00:00'), new FakeItem('t2', '2026-01-02T03:04:05+00:00')], $state->likedSongs);
        self::assertSame(['t1', 't2'], array_map(static fn (FakeTrack $track): string => $track->id, $state->tracks));
    }

    #[Test]
    public function the_sample_has_every_track_once_with_its_details_from_its_first_row(): void
    {
        $state = new ExportifyImporter()->import(self::SAMPLE);

        self::assertCount(31, $state->tracks, "29 liked, Moss & Ember and Basalt Choir's second id");
        self::assertCount(29, $state->likedSongs);
        self::assertEquals(
            new FakeTrack('KcoOA5EFSjtqYbKw7wKboX', 'Copper Wire', ['Nordvik Collective'], 218000, 'ZZFK2110005', '2021-11-05', '8A', 112.11),
            $state->track('KcoOA5EFSjtqYbKw7wKboX'),
        );
    }

    #[Test]
    public function a_track_in_two_rows_keeps_the_details_of_the_first(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\na.csv,A,true\n");
        file_put_contents($this->directory.'/a.csv', self::csv([self::row(['Track Name' => 'Copper Wire']), self::row(['Track Name' => 'Copper Wire (edit)'])]));

        self::assertSame('Copper Wire', $this->onlyTrack()->title);
    }

    #[Test]
    public function splits_artists_on_comma_but_not_on_escaped_comma(): void
    {
        $this->givenRow(['Artist Name(s)' => 'Lune, Ola Brisk,Crosby\\, Stills']);

        self::assertSame(['Lune', 'Ola Brisk', 'Crosby, Stills'], $this->onlyTrack()->artists);
    }

    #[Test]
    public function maps_spotify_key_and_mode_to_camelot(): void
    {
        $cases = [['2', '0', '7A'], ['9', '0', '8A'], ['0', '0', '5A'], ['11', '0', '10A'], ['0', '1', '8B'], ['11', '1', '1B'],
            ['8', '1', '4B'], ['4', '1', '12B'], ['4.0', '1', '12B']]; // 4.0: as a spreadsheet may save it
        foreach ($cases as [$key, $mode, $camelot]) {
            $this->givenRow(['Key' => $key, 'Mode' => $mode]);

            self::assertSame($camelot, $this->onlyTrack()->key, "key {$key}, mode {$mode}");
        }
    }

    #[Test]
    public function empty_tempo_or_key_means_unknown(): void
    {
        foreach ([['', '0'], ['5', ''], ['-1', '1'], ['12', '0'], ['', '']] as [$key, $mode]) {
            $this->givenRow(['Key' => $key, 'Mode' => $mode, 'Tempo' => '']);

            self::assertNull($this->onlyTrack()->key, "key \"{$key}\", mode \"{$mode}\"");
            self::assertNull($this->onlyTrack()->bpm);
        }
        $this->givenRow(['Tempo' => '112.5']);
        self::assertSame(112.5, $this->onlyTrack()->bpm);
    }

    #[Test]
    public function release_date_keeps_its_precision(): void
    {
        foreach (['2019', '2019-03', '2019-03-15'] as $released) {
            $this->givenRow(['Album Release Date' => $released]);

            self::assertSame($released, $this->onlyTrack()->released);
        }
        foreach (['', '0000'] as $unknown) { // Spotify says 0000 when it does not know the year
            $this->givenRow(['Album Release Date' => $unknown]);
            self::assertNull($this->onlyTrack()->released);
        }
    }

    #[Test]
    public function empty_isrc_and_added_at_are_unknown(): void
    {
        $this->givenRow(['ISRC' => '', 'Added At' => '']);

        self::assertNull($this->onlyTrack()->isrc);
        self::assertEquals([new FakeItem('t1', null)], new ExportifyImporter()->import($this->directory)->playlists[0]->items);
    }

    #[Test]
    public function a_bad_duration_or_added_at_is_refused(): void
    {
        foreach ([['Track Duration (ms)' => '2:18', '"2:18" is not a duration in ms.'], ['Track Duration (ms)' => '', '"" is not a duration in ms.'],
            ['Track Duration (ms)' => "301000\n", "\"301000\n\" is not a duration in ms."],
            ['Added At' => '2026-11-20', '"2026-11-20" is not an Added At timestamp.']] as $case) {
            $message = array_pop($case);
            $this->givenRow($case);
            try {
                new ExportifyImporter()->import($this->directory);
                self::fail('accepted: '.$message);
            } catch (\RuntimeException $e) {
                self::assertSame($message, $e->getMessage());
            }
        }
    }

    #[Test]
    public function a_second_import_starts_from_scratch(): void
    {
        $importer = new ExportifyImporter();
        $importer->import(self::SAMPLE);
        $this->givenRow([]);

        self::assertCount(1, $importer->import($this->directory)->tracks);
    }

    #[Test]
    public function a_quoted_comma_stays_in_its_field(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\na.csv,\"Drift, Return\",true\n");
        file_put_contents($this->directory.'/a.csv', self::csv([self::row(['Track Name' => 'Drift, Return'])]));

        $state = new ExportifyImporter()->import($this->directory);

        self::assertSame('Drift, Return', $state->playlists[0]->name);
        self::assertSame('Drift, Return', $state->tracks[0]->title);
    }

    #[Test]
    public function a_missing_file_is_named(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\nmissing.csv,Missing,true\n");

        $this->expectExceptionMessage('No Exportify file at '.$this->directory.'/missing.csv.');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_missing_manifest_is_named(): void
    {
        $this->expectExceptionMessage('No Exportify file at '.$this->directory.'/playlists.csv.');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function an_editable_flag_other_than_true_or_false_is_refused(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'yes', []);

        $this->expectExceptionMessage('Editable is "true" or "false", got "yes".');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_missing_column_is_named(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Title,Editable\na.csv,A,true\n");
        file_put_contents($this->directory.'/a.csv', "\"Track URI\"\n");

        $this->expectExceptionMessage('An Exportify row has no column "Name".');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_row_with_another_number_of_columns_is_refused(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\na.csv,A\n");

        $this->expectExceptionMessage($this->directory.'/playlists.csv has a row with another number of columns than its header.');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_track_uri_without_an_id_is_refused(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'true', ['spotify:track:']);

        $this->expectExceptionMessage('"spotify:track:" is not a track URI.');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_blank_line_is_an_empty_field(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'true', []);
        file_put_contents($this->directory.'/a.csv', "Track URI\n\n");

        $this->expectExceptionMessage('"" is not a track URI.');

        new ExportifyImporter()->import($this->directory);
    }

    #[Test]
    public function a_uri_without_colons_is_the_id_itself(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'true', ['t1']);

        self::assertSame('t1', new ExportifyImporter()->import($this->directory)->playlists[0]->items[0]->track);
    }

    /** @param list<string> $uris */
    private function givenPlaylist(string $file, string $name, string $editable, array $uris): void
    {
        $manifest = $this->directory.'/playlists.csv';
        if (!is_file($manifest)) {
            file_put_contents($manifest, "File,Name,Editable\n");
        }
        file_put_contents($manifest, "{$file},{$name},{$editable}\n", \FILE_APPEND);
        file_put_contents($this->directory.'/'.$file, self::csv(array_map(static fn (string $uri): array => self::row(['Track URI' => $uri]), $uris)));
    }

    /**
     * A sample with one playlist of one track, the row's defaults overridden.
     *
     * @param array<string, string> $values
     */
    private function givenRow(array $values): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\na.csv,A,true\n");
        file_put_contents($this->directory.'/a.csv', self::csv([self::row($values)]));
    }

    private function onlyTrack(): FakeTrack
    {
        $tracks = new ExportifyImporter()->import($this->directory)->tracks;
        self::assertCount(1, $tracks);

        return $tracks[0];
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, string>
     */
    private static function row(array $values): array
    {
        return $values + ['Track URI' => 'spotify:track:t1', 'Track Name' => 'x', 'Artist Name(s)' => 'Ilse Dun', 'Album Release Date' => '2025-02',
            'Track Duration (ms)' => '301000', 'ISRC' => 'ZZFK2510002', 'Added At' => '2026-01-02T03:04:05Z', 'Key' => '0', 'Mode' => '0',
            'Tempo' => '100.960'];
    }

    /** @param list<array<string, string>> $rows */
    private static function csv(array $rows): string
    {
        return self::line(array_keys(self::row([]))).implode('', array_map(static fn (array $row): string => self::line(array_values(array_replace(self::row([]), $row))), $rows));
    }

    /** @param list<string> $fields */
    private static function line(array $fields): string
    {
        return implode(',', array_map(static fn (string $field): string => '"'.str_replace('"', '""', $field).'"', $fields))."\n";
    }
}
