<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * Her Spotify library as a MusicSource. Items are read from /playlists/{id}/items only: the old /tracks is closed
 * (spike 1). She can change her own playlists and the collaborative ones; a followed playlist is read only, and
 * Spotify may keep its items closed (403): ItemsNotReadable.
 */
final readonly class SpotifyMusicSource implements MusicSource
{
    private const int PLAYLISTS_PER_PAGE = 50;
    private const int ITEMS_PER_PAGE = 100;
    private const int SAVED_TRACKS_PER_PAGE = 50;

    public function __construct(private SpotifyApi $api)
    {
    }

    public function playlists(): array
    {
        $me = SpotifyJson::string($this->api->get('me'), 'id');
        $playlists = [];
        foreach ($this->api->pages('me/playlists', ['limit' => self::PLAYLISTS_PER_PAGE]) as $playlist) {
            $owner = SpotifyJson::string(SpotifyJson::objectIn($playlist, 'owner'), 'id');
            $playlists[] = new SourcePlaylist(
                new PlaylistReference(Source::Spotify, SpotifyJson::string($playlist, 'id')),
                SpotifyJson::string($playlist, 'name'),
                new SnapshotId(SpotifyJson::string($playlist, 'snapshot_id')),
                $me === $owner || SpotifyJson::bool($playlist, 'collaborative'),
                true,
                // February 2026 renamed `tracks` to `items`; either may come.
                SpotifyJson::int(SpotifyJson::optionalObjectIn($playlist, 'items') ?? SpotifyJson::objectIn($playlist, 'tracks'), 'total'),
            );
        }

        return $playlists;
    }

    public function items(PlaylistReference $playlist): array
    {
        try {
            return $this->tracks('playlists/'.rawurlencode($playlist->externalId).'/items', self::ITEMS_PER_PAGE, SpotifyTrackMapper::PLAYLIST_ENTRY);
        } catch (SpotifyRefused $refused) {
            throw 403 === $refused->status ? new ItemsNotReadable($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    public function likedSongs(): array
    {
        return $this->tracks('me/tracks', self::SAVED_TRACKS_PER_PAGE, SpotifyTrackMapper::SAVED_TRACK);
    }

    public function snapshotOf(PlaylistReference $playlist): SnapshotId
    {
        return new SnapshotId(SpotifyJson::string($this->api->get('playlists/'.rawurlencode($playlist->externalId), ['fields' => 'snapshot_id']), 'snapshot_id'));
    }

    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId
    {
        throw new ChangeRefused('Flowkey does not change Spotify playlists yet.');
    }

    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
    {
        throw new ChangeRefused('Flowkey does not change Spotify playlists yet.');
    }

    /** @return list<SourceTrack> the Spotify tracks among the entries, in order; local files and episodes left out */
    private function tracks(string $path, int $perPage, string $key): array
    {
        $tracks = [];
        foreach ($this->api->pages($path, ['limit' => $perPage]) as $entry) {
            $track = SpotifyTrackMapper::sourceTrack($entry, $key);
            if (null !== $track) {
                $tracks[] = $track;
            }
        }

        return $tracks;
    }
}
