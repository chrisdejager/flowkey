<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Library\Application\Port\OtherEntry;
use App\Library\Application\Port\OtherEntryKind;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\InvalidValue;
use App\Library\Domain\Position;
use App\Library\Domain\ReleaseDate;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * Spotify's track JSON → a SourceTrack. A playlist entry holds its track under `item`, a saved track (Liked songs)
 * under `track` (spike, February 2026). Only Spotify tracks become one: a local file has no Spotify id, an episode
 * is no recording, and a track Spotify took away comes as null. In a playlist those become an OtherEntry.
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
        if (null === $track || SpotifyJson::bool($entry, 'is_local') || 'track' !== ($track['type'] ?? 'track') || self::isEpisode($track)) {
            return null;
        }
        $id = SpotifyJson::optionalString($track, 'id');
        if (null === $id) {
            return null;
        }
        $addedAt = SpotifyJson::optionalString($entry, 'added_at');

        return new SourceTrack(
            new TrackReference(Source::Spotify, $id),
            SpotifyJson::text($track, 'name'),
            array_map(static fn (array $artist): string => SpotifyJson::text($artist, 'name'), SpotifyJson::objectsIn($track, 'artists')),
            SpotifyJson::int($track, 'duration_ms'),
            SpotifyJson::optionalString(SpotifyJson::optionalObjectIn($track, 'external_ids') ?? [], 'isrc'),
            self::released(SpotifyJson::optionalObjectIn($track, 'album') ?? []),
            null === $addedAt ? null : new \DateTimeImmutable($addedAt),
        );
    }

    /**
     * A playlist entry that is no Spotify track (sourceTrack gave none), at its position in the playlist: a local file
     * with its name and artists, an episode with its name and show, or else unavailable (a track Spotify took away, an
     * empty entry, a track without an id, a chapter). Unlike a track's, these fields are read leniently: only the text
     * of a greyed row is at stake, so a missing, empty or odd one is none rather than a failed read of the playlist.
     *
     * @param array<string, mixed>|null $entry
     */
    public static function otherEntry(?array $entry, Position $at): OtherEntry
    {
        $item = null === $entry ? null : SpotifyJson::optionalObjectIn($entry, self::PLAYLIST_ENTRY);
        if (null === $item) {
            return new OtherEntry($at, OtherEntryKind::Unavailable, null, null);
        }
        if (true === ($entry['is_local'] ?? null)) {
            $artists = array_filter(array_map(static fn (mixed $artist): ?string => \is_array($artist) ? self::displayText($artist['name'] ?? null) : null,
                \is_array($item['artists'] ?? null) ? $item['artists'] : []), static fn (?string $artist): bool => null !== $artist);

            return new OtherEntry($at, OtherEntryKind::LocalFile, self::displayText($item['name'] ?? null), [] === $artists ? null : implode(', ', $artists));
        }
        if (self::isEpisode($item)) {
            $show = $item['show'] ?? null;

            return new OtherEntry($at, OtherEntryKind::Episode, self::displayText($item['name'] ?? null),
                \is_array($show) ? self::displayText($show['name'] ?? null) : null);
        }

        return new OtherEntry($at, OtherEntryKind::Unavailable, null, null);
    }

    /** Text a greyed row can show: a non-empty string, else none. */
    private static function displayText(mixed $value): ?string
    {
        return \is_string($value) && '' !== $value ? $value : null;
    }

    /**
     * Asked for (`additional_types`), Spotify hands out an episode as one; otherwise as a track marked `episode`.
     *
     * @param array<string, mixed> $item
     */
    private static function isEpisode(array $item): bool
    {
        return 'episode' === ($item['type'] ?? 'track') || true === ($item['episode'] ?? null);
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
