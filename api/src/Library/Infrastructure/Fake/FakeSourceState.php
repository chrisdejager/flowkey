<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/**
 * Everything the fake source holds, in the shape it is stored in (JsonFileFakeSourceStore). Seeded from the fixtures
 * by ExportifyImporter; later slices add the tracks' details and Liked songs.
 */
final readonly class FakeSourceState
{
    /** @param list<FakePlaylist> $playlists */
    public function __construct(public array $playlists)
    {
    }

    /** @return array{playlists: list<array{id: string, name: string, editable: bool, snapshot: string, tracks: list<string>}>} */
    public function toArray(): array
    {
        return ['playlists' => array_map(static fn (FakePlaylist $playlist): array => [
            'id' => $playlist->id,
            'name' => $playlist->name,
            'editable' => $playlist->editable,
            'snapshot' => $playlist->snapshot,
            'tracks' => $playlist->tracks,
        ], $this->playlists)];
    }

    /** The inverse of toArray(), for data read back from storage: anything of another shape is refused. */
    public static function fromArray(mixed $data): self
    {
        $playlists = self::field($data, 'playlists');
        if (!\is_array($playlists) || !array_is_list($playlists)) {
            throw self::corrupt('playlists is not a list');
        }

        return new self(array_map(static fn (mixed $playlist): FakePlaylist => new FakePlaylist(
            self::string($playlist, 'id'),
            self::string($playlist, 'name'),
            self::bool($playlist, 'editable'),
            self::string($playlist, 'snapshot'),
            self::stringList($playlist, 'tracks'),
        ), $playlists));
    }

    private static function field(mixed $data, string $key): mixed
    {
        if (!\is_array($data) || !\array_key_exists($key, $data)) {
            throw self::corrupt(\sprintf('%s is missing', $key));
        }

        return $data[$key];
    }

    private static function string(mixed $data, string $key): string
    {
        $value = self::field($data, $key);

        return \is_string($value) ? $value : throw self::corrupt(\sprintf('%s is not a string', $key));
    }

    private static function bool(mixed $data, string $key): bool
    {
        $value = self::field($data, $key);

        return \is_bool($value) ? $value : throw self::corrupt(\sprintf('%s is not a boolean', $key));
    }

    /** @return list<string> */
    private static function stringList(mixed $data, string $key): array
    {
        $value = self::field($data, $key);
        if (!\is_array($value) || !array_is_list($value)) {
            throw self::corrupt(\sprintf('%s is not a list', $key));
        }

        return array_map(static fn (mixed $item): string => \is_string($item) ? $item : throw self::corrupt(\sprintf('%s holds a non-string', $key)), $value);
    }

    private static function corrupt(string $reason): \UnexpectedValueException
    {
        return new \UnexpectedValueException(\sprintf('The fake source state is corrupt (%s): run make fixtures.', $reason));
    }
}
