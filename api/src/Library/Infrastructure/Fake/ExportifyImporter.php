<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * Reads an Exportify "Export all" (one CSV per playlist, rows in playlist order) plus our playlists.csv manifest
 * (File, Name, Editable: Exportify's file names lose the real name and the export has no editable flag) into the
 * fake source's state. liked_songs.csv is her Liked songs, not a playlist (imported in slice 2).
 *
 * The export has no playlist id or snapshot id, so the file name (without .csv) is the playlist's id in the fake
 * source, and the snapshot is a hash of its track ids: the same export always gives the same state.
 */
final class ExportifyImporter
{
    private const string MANIFEST = 'playlists.csv';
    private const string LIKED_SONGS = 'liked_songs.csv';

    public function import(string $directory): FakeSourceState
    {
        $playlists = [];
        foreach ($this->rows($directory.'/'.self::MANIFEST) as $entry) {
            $file = self::column($entry, 'File');
            if (self::LIKED_SONGS === $file) {
                continue;
            }

            $tracks = array_map(
                static fn (array $row): string => self::trackId(self::column($row, 'Track URI')),
                $this->rows($directory.'/'.$file),
            );
            $playlists[] = new FakePlaylist(
                basename($file, '.csv'),
                self::column($entry, 'Name'),
                self::flag(self::column($entry, 'Editable')),
                substr(hash('sha256', implode("\n", $tracks)), 0, 16),
                $tracks,
            );
        }

        return new FakeSourceState($playlists);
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

    private static function flag(string $value): bool
    {
        return match ($value) {
            'true' => true,
            'false' => false,
            default => throw new \RuntimeException(\sprintf('Editable is "true" or "false", got "%s".', $value)),
        };
    }
}
