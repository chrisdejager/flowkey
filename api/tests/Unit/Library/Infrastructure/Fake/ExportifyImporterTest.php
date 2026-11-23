<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure\Fake;

use App\Library\Infrastructure\Fake\ExportifyImporter;
use App\Library\Infrastructure\Fake\FakePlaylist;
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
            array_map(static fn (FakePlaylist $p): array => [$p->id, $p->name, $p->editable, \count($p->tracks)], $state->playlists),
        );
    }

    #[Test]
    public function tracks_are_the_ids_of_the_track_uris_in_row_order(): void
    {
        $state = new ExportifyImporter()->import(self::SAMPLE);

        self::assertSame(['D05pOY0HrKe1ljoPJgKhHr', 'MuUmNc6IP2LmirzTLh6zFL'], \array_slice($state->playlists[1]->tracks, 0, 2));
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
    public function liked_songs_are_not_a_playlist(): void
    {
        $this->givenPlaylist('liked_songs.csv', 'Liked Songs', 'true', ['spotify:track:t1']);
        $this->givenPlaylist('a.csv', 'A', 'false', []);

        $playlists = new ExportifyImporter()->import($this->directory)->playlists;

        self::assertEquals([new FakePlaylist('a', 'A', false, substr(hash('sha256', ''), 0, 16), [])], $playlists);
    }

    #[Test]
    public function a_quoted_comma_stays_in_its_field(): void
    {
        file_put_contents($this->directory.'/playlists.csv', "File,Name,Editable\na.csv,\"Drift, Return\",true\n");
        file_put_contents($this->directory.'/a.csv', "\"Track URI\",\"Track Name\"\n\"spotify:track:t1\",\"Drift, Return\"\n");

        $playlists = new ExportifyImporter()->import($this->directory)->playlists;

        self::assertSame('Drift, Return', $playlists[0]->name);
        self::assertSame(['t1'], $playlists[0]->tracks);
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
    public function a_uri_without_colons_is_the_id_itself(): void
    {
        $this->givenPlaylist('a.csv', 'A', 'true', ['t1']);

        self::assertSame(['t1'], new ExportifyImporter()->import($this->directory)->playlists[0]->tracks);
    }

    /** @param list<string> $uris */
    private function givenPlaylist(string $file, string $name, string $editable, array $uris): void
    {
        $manifest = $this->directory.'/playlists.csv';
        if (!is_file($manifest)) {
            file_put_contents($manifest, "File,Name,Editable\n");
        }
        file_put_contents($manifest, "{$file},{$name},{$editable}\n", \FILE_APPEND);
        file_put_contents($this->directory.'/'.$file, "\"Track URI\",\"Track Name\"\n".implode('', array_map(static fn (string $uri): string => "\"{$uri}\",\"x\"\n", $uris)));
    }
}
