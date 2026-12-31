<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Domain\ReleaseDate;

/**
 * Reads an Exportify "Export all" (one CSV per playlist, rows in playlist order) plus our playlists.csv manifest
 * (File, Name, Editable: Exportify's file names lose the real name and the export has no editable flag) into the
 * fake source's state. liked_songs.csv is the DJ's Liked songs, not a playlist. Every value is parsed here, once.
 *
 * The export has no playlist id or snapshot id, so the file name (without .csv) is the playlist's id in the fake
 * source, and the snapshot is a hash of its track ids: the same export always gives the same state. A track's details
 * come from its first row in manifest order. Key, Mode and Tempo (the export's audio features) become the Camelot key
 * and BPM the fake audio feature provider hands out.
 */
final class ExportifyImporter
{
    private const string MANIFEST = 'playlists.csv';
    private const string LIKED_SONGS = 'liked_songs.csv';

    /** Camelot number per Spotify pitch class (0 = C … 11 = B), for minor (A) and major (B). */
    private const array CAMELOT_MINOR = [5, 12, 7, 2, 9, 4, 11, 6, 1, 8, 3, 10];
    private const array CAMELOT_MAJOR = [8, 3, 10, 5, 12, 7, 2, 9, 4, 11, 6, 1];

    public function import(string $directory): FakeSourceState
    {
        $tracks = [];
        $playlists = [];
        $likedSongs = [];
        foreach ($this->rows($directory.'/'.self::MANIFEST) as $entry) {
            $file = self::column($entry, 'File');
            $items = $this->items($directory.'/'.$file, $tracks);
            if (self::LIKED_SONGS === $file) {
                $likedSongs = $items;
                continue;
            }

            $playlists[] = new FakePlaylist(
                basename($file, '.csv'),
                self::column($entry, 'Name'),
                self::flag(self::column($entry, 'Editable')),
                FakePlaylist::snapshotOf($items),
                $items,
            );
        }

        return new FakeSourceState($playlists, array_values($tracks), $likedSongs);
    }

    /**
     * @param array<string, FakeTrack> $tracks by track id, in order of first appearance; a new track is added
     *
     * @return list<FakeItem>
     */
    private function items(string $path, array &$tracks): array
    {
        $items = [];
        foreach ($this->rows($path) as $row) {
            $id = self::trackId(self::column($row, 'Track URI'));
            $tracks[$id] ??= self::track($id, $row);
            $addedAt = self::column($row, 'Added At');
            $items[] = new FakeItem($id, '' === $addedAt ? null : self::timestamp($addedAt));
        }

        return $items;
    }

    /** What Spotify's album release date says when it does not know the year. */
    private const string UNKNOWN_YEAR = '0000';

    /** @param array<string, string> $row */
    private static function track(string $id, array $row): FakeTrack
    {
        $isrc = self::column($row, 'ISRC');
        $released = self::column($row, 'Album Release Date');
        $tempo = self::column($row, 'Tempo');

        return new FakeTrack(
            $id,
            self::column($row, 'Track Name'),
            self::artists(self::column($row, 'Artist Name(s)')),
            self::number(self::column($row, 'Track Duration (ms)')),
            '' === $isrc ? null : $isrc,
            '' === $released || self::UNKNOWN_YEAR === $released ? null : ReleaseDate::fromSourceString($released)->toSourceString(),
            self::camelot(self::column($row, 'Key'), self::column($row, 'Mode')),
            '' === $tempo ? null : (float) $tempo,
        );
    }

    /** @return list<array<string, string>> every data row, keyed by the header row */
    private function rows(string $path): array
    {
        $handle = is_file($path) ? fopen($path, 'r') : false;
        if (false === $handle) {
            throw new \RuntimeException(\sprintf('No Exportify file at %s.', $path));
        }

        try {
            $header = $this->line($handle) ?? [];
            $rows = [];
            while (null !== ($line = $this->line($handle))) {
                $rows[] = array_combine($header, $line);
            }

            return $rows;
        } catch (\ValueError) {
            throw new \RuntimeException(\sprintf('%s has a row with another number of columns than its header.', $path));
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     *
     * @return list<string>|null the fields of the next line, null at the end of the file
     */
    private function line($handle): ?array
    {
        // No escape character: Exportify quotes with "" only (RFC 4180).
        $fields = fgetcsv($handle, null, ',', '"', '');

        return false === $fields ? null : array_map(strval(...), $fields);
    }

    /** @param array<string, string> $row */
    private static function column(array $row, string $name): string
    {
        return $row[$name] ?? throw new \RuntimeException(\sprintf('An Exportify row has no column "%s".', $name));
    }

    /** "spotify:track:4uLU6hMCjMI75M1A2tKUQC" → "4uLU6hMCjMI75M1A2tKUQC" */
    private static function trackId(string $uri): string
    {
        $colon = strrpos($uri, ':');
        $id = false === $colon ? $uri : substr($uri, $colon + 1);

        return '' !== $id ? $id : throw new \RuntimeException(\sprintf('"%s" is not a track URI.', $uri));
    }

    /**
     * Exportify joins the artists with a comma and escapes a comma inside a name as "\,".
     *
     * @return list<string>
     */
    private static function artists(string $names): array
    {
        return array_map(
            static fn (string $name): string => str_replace('\,', ',', trim($name)),
            preg_split('/(?<!\\\\),/', $names) ?: [],
        );
    }

    /** Spotify's pitch class (0–11, -1 when it found none) and mode (1 major, 0 minor) as a Camelot code. */
    private static function camelot(string $key, string $mode): ?string
    {
        $numbers = match ($mode) {
            '0' => self::CAMELOT_MINOR,
            '1' => self::CAMELOT_MAJOR,
            default => null,
        };
        $number = null === $numbers ? null : ($numbers[(int) $key] ?? null);

        return null === $number || '' === $key ? null : $number.('0' === $mode ? 'A' : 'B');
    }

    private static function number(string $value): int
    {
        return 1 === preg_match('/^\d+$/D', $value) ? (int) $value : throw new \RuntimeException(\sprintf('"%s" is not a duration in ms.', $value));
    }

    /** "2026-11-20T20:24:31Z" → "2026-11-20T20:24:31+00:00" (DATE_ATOM) */
    private static function timestamp(string $value): string
    {
        $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);

        return false !== $time ? $time->format(\DATE_ATOM) : throw new \RuntimeException(\sprintf('"%s" is not an Added At timestamp.', $value));
    }

    private static function flag(string $value): bool
    {
        return match ($value) {
            'true' => true,
            'false' => false,
            default => throw new \RuntimeException(\sprintf('Editable is "true" or "false", got "%s".', $value)),
        };
    }
}
