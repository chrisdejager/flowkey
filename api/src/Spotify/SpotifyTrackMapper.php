<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * Spotify's track JSON → a SourceTrack. A playlist entry holds its track under `item`, a saved track (Liked songs)
 * under `track` (spike, February 2026). Only Spotify tracks become one: a local file has no Spotify id, an episode
 * is no recording, and a track Spotify took away comes as null.
 */
final class SpotifyTrackMapper
{
    public const string PLAYLIST_ENTRY = 'item';
    public const string SAVED_TRACK = 'track';

    /** How long the release date is at each precision Spotify names. */
    private const array PRECISION_LENGTH = ['year' => 4, 'month' => 7, 'day' => 10];

    /** @param array<string, mixed> $entry */
    public static function sourceTrack(array $entry, string $key): ?SourceTrack
    {
        $track = SpotifyJson::optionalObjectIn($entry, $key);
        if (null === $track || SpotifyJson::bool($entry, 'is_local') || 'track' !== ($track['type'] ?? 'track')) {
            return null;
        }
        $id = SpotifyJson::optionalString($track, 'id');
        if (null === $id) {
            return null;
        }
        $addedAt = SpotifyJson::optionalString($entry, 'added_at');

        return new SourceTrack(
            new TrackReference(Source::Spotify, $id),
            SpotifyJson::string($track, 'name'),
            array_map(static fn (array $artist): string => SpotifyJson::string($artist, 'name'), SpotifyJson::objectsIn($track, 'artists')),
            SpotifyJson::int($track, 'duration_ms'),
            SpotifyJson::optionalString(SpotifyJson::optionalObjectIn($track, 'external_ids') ?? [], 'isrc'),
            self::released(SpotifyJson::optionalObjectIn($track, 'album') ?? []),
            null === $addedAt ? null : new \DateTimeImmutable($addedAt),
        );
    }

    /**
     * Cut to the precision Spotify names, as it sometimes gives a full date for a year; a date it does not know
     * ("0000") is none.
     *
     * @param array<string, mixed> $album
     */
    private static function released(array $album): ?ReleaseDate
    {
        $date = SpotifyJson::optionalString($album, 'release_date');
        $length = self::PRECISION_LENGTH[SpotifyJson::optionalString($album, 'release_date_precision') ?? 'day'] ?? null;
        try {
            return null === $date ? null : ReleaseDate::fromSourceString(substr($date, 0, $length));
        } catch (InvalidValue) {
            return null;
        }
    }
}
