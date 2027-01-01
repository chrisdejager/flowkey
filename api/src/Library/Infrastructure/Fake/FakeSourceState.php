<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Application\Port\OtherEntryKind;

/**
 * Everything the fake source holds, in the shape it is stored in (JsonFileFakeSourceStore): the DJ's playlists, their
 * Liked songs and the details of every track in them. Seeded from the fixtures by ExportifyImporter. $busyUntil is its
 * busy mode (flowkey:fake-source:busy): until then every call is busy, as Spotify is while it blocks Flowkey.
 */
final readonly class FakeSourceState
{
    /**
     * @param list<FakePlaylist> $playlists
     * @param list<FakeTrack>    $tracks
     * @param list<FakeItem>     $likedSongs
     */
    public function __construct(public array $playlists, public array $tracks = [], public array $likedSongs = [],
        public ?\DateTimeImmutable $busyUntil = null)
    {
        $byId = [];
        foreach ($tracks as $track) {
            $byId[$track->id] ??= $track; // the first one wins, as when searching the list
        }
        $this->trackById = $byId;
    }

    /** @var array<string, FakeTrack> the tracks by id: a library of 15,000 tracks is looked up 40,000 times in a sync */
    private array $trackById;

    public function playlist(string $id): FakePlaylist
    {
        foreach ($this->playlists as $playlist) {
            if ($playlist->id === $id) {
                return $playlist;
            }
        }

        throw new \RuntimeException(\sprintf('The fake source has no playlist "%s".', $id));
    }

    /** This state with $playlist in place of the playlist with its id. */
    public function withPlaylist(FakePlaylist $playlist): self
    {
        $this->playlist($playlist->id); // throws when there is none

        return new self(
            array_map(static fn (FakePlaylist $old): FakePlaylist => $old->id === $playlist->id ? $playlist : $old, $this->playlists),
            $this->tracks,
            $this->likedSongs,
            $this->busyUntil,
        );
    }

    /** This state with a new playlist on top of the DJ's library: the newest first. */
    public function withNewPlaylist(FakePlaylist $playlist): self
    {
        return new self([$playlist, ...$this->playlists], $this->tracks, $this->likedSongs, $this->busyUntil);
    }

    /** This state with one more Liked song, the newest first; one that is there already stays. */
    public function withLiked(FakeItem $item): self
    {
        foreach ($this->likedSongs as $liked) {
            if ($liked->track === $item->track) {
                return $this;
            }
        }

        return new self($this->playlists, $this->tracks, [$item, ...$this->likedSongs], $this->busyUntil);
    }

    /** This state, busy until $until (null: not busy). */
    public function withBusyUntil(?\DateTimeImmutable $until): self
    {
        return new self($this->playlists, $this->tracks, $this->likedSongs, $until);
    }

    public function hasTrack(string $id): bool
    {
        return isset($this->trackById[$id]);
    }

    public function track(string $id): FakeTrack
    {
        return $this->trackById[$id] ?? throw new \RuntimeException(\sprintf('The fake source has no track "%s".', $id));
    }

    /**
     * @return array{
     *     playlists: list<array{id: string, name: string, editable: bool, snapshot: string, items: list<array{track: string, addedAt: string|null, other: string|null, by: string|null}>}>,
     *     tracks: list<array{id: string, title: string, artists: list<string>, durationMs: int, isrc: string|null, released: string|null, key: string|null, bpm: float|null}>,
     *     likedSongs: list<array{track: string, addedAt: string|null, other: string|null, by: string|null}>,
     *     busyUntil: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'playlists' => array_map(static fn (FakePlaylist $playlist): array => [
                'id' => $playlist->id,
                'name' => $playlist->name,
                'editable' => $playlist->editable,
                'snapshot' => $playlist->snapshot,
                'items' => array_map(self::itemToArray(...), $playlist->items),
            ], $this->playlists),
            'tracks' => array_map(static fn (FakeTrack $track): array => [
                'id' => $track->id,
                'title' => $track->title,
                'artists' => $track->artists,
                'durationMs' => $track->durationMs,
                'isrc' => $track->isrc,
                'released' => $track->released,
                'key' => $track->key,
                'bpm' => $track->bpm,
            ], $this->tracks),
            'likedSongs' => array_map(self::itemToArray(...), $this->likedSongs),
            'busyUntil' => $this->busyUntil?->format(\DATE_ATOM),
        ];
    }

    /** The inverse of toArray(), for data read back from storage: anything of another shape is refused. */
    public static function fromArray(mixed $data): self
    {
        return new self(
            array_map(static fn (mixed $playlist): FakePlaylist => new FakePlaylist(
                self::string($playlist, 'id'),
                self::string($playlist, 'name'),
                self::bool($playlist, 'editable'),
                self::string($playlist, 'snapshot'),
                array_map(self::itemFromArray(...), self::list($playlist, 'items')),
            ), self::list($data, 'playlists')),
            array_map(static fn (mixed $track): FakeTrack => new FakeTrack(
                self::string($track, 'id'),
                self::string($track, 'title'),
                array_map(
                    static fn (mixed $artist): string => \is_string($artist) ? $artist : throw self::corrupt('artists holds a non-string'),
                    self::list($track, 'artists'),
                ),
                self::int($track, 'durationMs'),
                self::nullableString($track, 'isrc'),
                self::nullableString($track, 'released'),
                self::nullableString($track, 'key'),
                self::nullableFloat($track, 'bpm'),
            ), self::list($data, 'tracks')),
            array_map(self::itemFromArray(...), self::list($data, 'likedSongs')),
            self::busyUntil($data),
        );
    }

    /** A state saved before the busy mode has none. */
    private static function busyUntil(mixed $data): ?\DateTimeImmutable
    {
        $until = \is_array($data) && \array_key_exists('busyUntil', $data) ? self::nullableString($data, 'busyUntil') : null;
        if (null === $until) {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(\DATE_ATOM, $until) ?: throw self::corrupt(\sprintf('busyUntil is not a moment: %s', $until));
    }

    /** @return array{track: string, addedAt: string|null, other: string|null, by: string|null} */
    private static function itemToArray(FakeItem $item): array
    {
        return ['track' => $item->track, 'addedAt' => $item->addedAt, 'other' => $item->other?->value, 'by' => $item->by];
    }

    private static function itemFromArray(mixed $item): FakeItem
    {
        return new FakeItem(self::string($item, 'track'), self::nullableString($item, 'addedAt'), self::other($item),
            \is_array($item) && \array_key_exists('by', $item) ? self::nullableString($item, 'by') : null);
    }

    /** A state saved before other entries had a kind marks a local file with `localFile`, and one before that has neither. */
    private static function other(mixed $item): ?OtherEntryKind
    {
        if (\is_array($item) && \array_key_exists('other', $item)) {
            $other = self::nullableString($item, 'other');

            return null === $other ? null : (OtherEntryKind::tryFrom($other) ?? throw self::corrupt(\sprintf('other is not a kind of entry: %s', $other)));
        }

        return \is_array($item) && \array_key_exists('localFile', $item) && self::bool($item, 'localFile') ? OtherEntryKind::LocalFile : null;
    }

    private static function field(mixed $data, string $key): mixed
    {
        if (!\is_array($data) || !\array_key_exists($key, $data)) {
            throw self::corrupt(\sprintf('%s is missing', $key));
        }

        return $data[$key];
    }

    /** @return list<mixed> */
    private static function list(mixed $data, string $key): array
    {
        $value = self::field($data, $key);

        return \is_array($value) && array_is_list($value) ? $value : throw self::corrupt(\sprintf('%s is not a list', $key));
    }

    private static function string(mixed $data, string $key): string
    {
        $value = self::field($data, $key);

        return \is_string($value) ? $value : throw self::corrupt(\sprintf('%s is not a string', $key));
    }

    private static function nullableString(mixed $data, string $key): ?string
    {
        $value = self::field($data, $key);

        return null === $value || \is_string($value) ? $value : throw self::corrupt(\sprintf('%s is not a string or null', $key));
    }

    private static function bool(mixed $data, string $key): bool
    {
        $value = self::field($data, $key);

        return \is_bool($value) ? $value : throw self::corrupt(\sprintf('%s is not a boolean', $key));
    }

    private static function int(mixed $data, string $key): int
    {
        $value = self::field($data, $key);

        return \is_int($value) ? $value : throw self::corrupt(\sprintf('%s is not an integer', $key));
    }

    /** JSON writes 112.0 as 112, so an integer is a float here too (the return type converts it). */
    private static function nullableFloat(mixed $data, string $key): ?float
    {
        $value = self::field($data, $key);

        return match (true) {
            null === $value => null,
            \is_int($value), \is_float($value) => $value,
            default => throw self::corrupt(\sprintf('%s is not a number or null', $key)),
        };
    }

    private static function corrupt(string $reason): \UnexpectedValueException
    {
        return new \UnexpectedValueException(\sprintf('The fake source state is corrupt (%s): run make fixtures.', $reason));
    }
}
