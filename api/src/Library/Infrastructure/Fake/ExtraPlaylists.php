<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\OtherEntryKind;

/**
 * Playlists an Exportify export cannot hold, added after the imported ones (`flowkey:fake-source:seed`): the export
 * leaves out local files and episodes, and a track Spotify removed is no row at all. Read from extra-playlists.json in
 * the export's directory when it is there (fixtures/exportify-sample has one; the made-up library, SampleLibrary, holds
 * such a set itself). Its tracks are ids of tracks in the export, so their details, key and BPM are the import's.
 *
 * Shape: {"playlists": [{"id", "name", "editable", "items": [{"track": id} | {"other": "local_file" | "episode",
 * "name", "by"?} | {"other": "unavailable"}]}]}; every entry in playlist order.
 */
final readonly class ExtraPlaylists
{
    public const string FILE = 'extra-playlists.json';

    public function addTo(FakeSourceState $state, string $directory): FakeSourceState
    {
        $path = $directory.'/'.self::FILE;
        if (!is_file($path)) {
            return $state;
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(\sprintf('%s is no valid JSON: %s', self::FILE, $e->getMessage()), previous: $e);
        }

        $playlists = $state->playlists;
        foreach (self::list($data, 'playlists') as $playlist) {
            $id = self::string($playlist, 'id');
            if (\in_array($id, array_map(static fn (FakePlaylist $taken): string => $taken->id, $playlists), true)) {
                throw self::refused(\sprintf('there is a playlist "%s" already', $id));
            }
            $items = array_map(static fn (mixed $item): FakeItem => self::item($item, $id, $state), self::list($playlist, 'items'));
            $playlists[] = new FakePlaylist($id, self::string($playlist, 'name'), self::bool($playlist, 'editable'), FakePlaylist::snapshotOf($items), $items);
        }

        return new FakeSourceState($playlists, $state->tracks, $state->likedSongs);
    }

    private static function item(mixed $item, string $playlist, FakeSourceState $state): FakeItem
    {
        if (!\is_array($item)) {
            throw self::refused(\sprintf('playlist "%s" holds an entry that is no object', $playlist));
        }
        if (\array_key_exists('track', $item)) {
            $track = self::string($item, 'track');

            return $state->hasTrack($track)
                ? new FakeItem($track)
                : throw self::refused(\sprintf('playlist "%s" holds the track "%s", which the export does not have', $playlist, $track));
        }

        $other = self::string($item, 'other');

        return match (OtherEntryKind::tryFrom($other)) {
            OtherEntryKind::LocalFile => FakeItem::localFile(self::string($item, 'name'), self::by($item)),
            OtherEntryKind::Episode => FakeItem::episode(self::string($item, 'name'), self::by($item)),
            OtherEntryKind::Unavailable => FakeItem::unavailable(),
            null => throw self::refused(\sprintf('"%s" is no kind of entry (local_file, episode, unavailable)', $other)),
        };
    }

    /** @param array<mixed> $item */
    private static function by(array $item): ?string
    {
        return \array_key_exists('by', $item) ? self::string($item, 'by') : null;
    }

    private static function field(mixed $data, string $key): mixed
    {
        return \is_array($data) && \array_key_exists($key, $data) ? $data[$key] : throw self::refused(\sprintf('"%s" is missing', $key));
    }

    private static function string(mixed $data, string $key): string
    {
        $value = self::field($data, $key);

        return \is_string($value) ? $value : throw self::refused(\sprintf('"%s" is not a string', $key));
    }

    private static function bool(mixed $data, string $key): bool
    {
        $value = self::field($data, $key);

        return \is_bool($value) ? $value : throw self::refused(\sprintf('"%s" is not true or false', $key));
    }

    /** @return list<mixed> */
    private static function list(mixed $data, string $key): array
    {
        $value = self::field($data, $key);

        return \is_array($value) && array_is_list($value) ? $value : throw self::refused(\sprintf('"%s" is not a list', $key));
    }

    private static function refused(string $problem): \RuntimeException
    {
        return new \RuntimeException(\sprintf('%s: %s.', self::FILE, $problem));
    }
}
