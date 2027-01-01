<?php

declare(strict_types=1);

namespace App\Spotify;

use App\Account\Application\AccessTokens;
use App\Library\Application\Port\ChangeRefused;
use App\Library\Application\Port\CreatedPlaylist;
use App\Library\Application\Port\ItemsNotReadable;
use App\Library\Application\Port\MusicSource;
use App\Library\Application\Port\PermissionMissing;
use App\Library\Application\Port\SourceItems;
use App\Library\Application\Port\SourcePlaylist;
use App\Library\Application\Port\SourcePlaylistPage;
use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\Source;
use App\Library\Domain\TrackReference;

/**
 * The DJ's Spotify library as a MusicSource. Items are read from /playlists/{id}/items only: the old /tracks is closed
 * (spike 1). The DJ can make a playlist and change their own and the collaborative ones, one track at a time (insert, remove, move);
 * a followed playlist is read only, and Spotify may keep its items closed (403): ItemsNotReadable.
 */
final readonly class SpotifyMusicSource implements MusicSource
{
    private const int PLAYLISTS_PER_PAGE = 50;
    private const int ITEMS_PER_PAGE = 100;
    private const int SAVED_TRACKS_PER_PAGE = 50;

    public function __construct(private SpotifyApi $api, private AccessTokens $tokens)
    {
    }

    /** The DJ's own playlists are told by their id at Spotify as their login stored it, so a page takes one call, not two. */
    public function playlistPage(int $offset): SourcePlaylistPage
    {
        $page = $this->api->get('me/playlists', ['limit' => self::PLAYLISTS_PER_PAGE, 'offset' => $offset]);
        $me = $this->tokens->accountId();
        $playlists = [];
        foreach (SpotifyJson::entriesIn($page, 'items') as $playlist) {
            if (null === $playlist) {
                continue;
            }
            $owner = SpotifyJson::string(SpotifyJson::objectIn($playlist, 'owner'), 'id');
            $playlists[] = new SourcePlaylist(
                new PlaylistReference(Source::Spotify, SpotifyJson::string($playlist, 'id')),
                SpotifyJson::text($playlist, 'name'),
                new SnapshotId(SpotifyJson::string($playlist, 'snapshot_id')),
                $me === $owner || SpotifyJson::bool($playlist, 'collaborative'),
                true,
                // February 2026 renamed `tracks` to `items`; either may come.
                SpotifyJson::int(SpotifyJson::optionalObjectIn($playlist, 'items') ?? SpotifyJson::objectIn($playlist, 'tracks'), 'total'),
            );
        }
        $next = null === SpotifyJson::optionalString($page, 'next') ? null : $offset + self::PLAYLISTS_PER_PAGE;

        return new SourcePlaylistPage($playlists, SpotifyJson::int($page, 'total'), $next);
    }

    public function items(PlaylistReference $playlist): SourceItems
    {
        try {
            // Episodes asked for as such, so they come with their show; Spotify's next links carry this on.
            return $this->entries(self::itemsPath($playlist), ['limit' => self::ITEMS_PER_PAGE, 'additional_types' => 'track,episode'], SpotifyTrackMapper::PLAYLIST_ENTRY);
        } catch (SpotifyRefused $refused) {
            throw 403 === $refused->status ? new ItemsNotReadable($refused->getMessage(), previous: $refused) : $refused;
        }
    }

    public function likedSongs(): array
    {
        return $this->entries('me/tracks', ['limit' => self::SAVED_TRACKS_PER_PAGE], SpotifyTrackMapper::SAVED_TRACK)->tracks;
    }

    /**
     * Its data first, as the call that likes it answers nothing. A 403 on that call is a login without
     * `user-library-modify`, which Flowkey asks for since 2027-01-01.
     */
    public function like(TrackReference $track, \DateTimeImmutable $at): SourceTrack
    {
        try {
            $entry = [SpotifyTrackMapper::SAVED_TRACK => $this->api->get('tracks/'.rawurlencode($track->externalId)), 'added_at' => $at->format(\DATE_ATOM)];
            $liked = SpotifyTrackMapper::sourceTrack($entry, SpotifyTrackMapper::SAVED_TRACK) ?? throw new ChangeRefused('Spotify has no such track to like.');
            $this->api->put(SpotifyApi::LIBRARY, ['uris' => 'spotify:track:'.$track->externalId]);
        } catch (SpotifyRefused $refused) {
            throw 403 === $refused->status ? new PermissionMissing($refused->getMessage(), previous: $refused) : self::asRefusedChange($refused);
        }

        return $liked;
    }

    public function snapshotOf(PlaylistReference $playlist): SnapshotId
    {
        return new SnapshotId(SpotifyJson::string($this->api->get('playlists/'.rawurlencode($playlist->externalId), ['fields' => 'snapshot_id']), 'snapshot_id'));
    }

    /** Only the name: Spotify makes the playlist public whatever `public` says (docs/plans/archive/ui-refresh/spike.md). */
    public function create(PlaylistName $name): CreatedPlaylist
    {
        $playlist = $this->change('POST', 'me/playlists', ['name' => $name->value]);

        return new CreatedPlaylist(new PlaylistReference(Source::Spotify, SpotifyJson::string($playlist, 'id')), self::snapshotIn($playlist));
    }

    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId
    {
        return $this->changeItems('POST', $playlist, ['uris' => ['spotify:track:'.$track->externalId], 'position' => $at->value]);
    }

    /**
     * By a top-level `positions` only: by uri Spotify removes every copy of the track, and `positions` inside an item
     * it ignores (spike 2). It ignores the snapshot id too, so none is sent; ensureCurrent checked the playlist.
     */
    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId
    {
        return $this->changeItems('DELETE', $playlist, ['positions' => [$at->value]]);
    }

    /**
     * Only two positions: the same call with `uris` replaces the whole playlist (SpotifyApi refuses to send that).
     * `insert_before` counts before the track is taken out, so on the way down it is one more than where the track ends
     * (docs/plans/archive/ui-refresh/spike.md).
     */
    public function move(PlaylistReference $playlist, Position $from, Position $to): SnapshotId
    {
        return $this->changeItems('PUT', $playlist, [
            'range_start' => $from->value,
            'insert_before' => $to->value > $from->value ? $to->value + 1 : $to->value,
            'range_length' => 1,
        ]);
    }

    /**
     * @param 'POST'|'PUT'|'DELETE' $method
     * @param array<string, mixed>  $body
     *
     * @throws ChangeRefused
     */
    private function changeItems(string $method, PlaylistReference $playlist, array $body): SnapshotId
    {
        return self::snapshotIn($this->change($method, self::itemsPath($playlist), $body));
    }

    /**
     * @param 'POST'|'PUT'|'DELETE' $method
     * @param array<string, mixed>  $body
     *
     * @return array<string, mixed>
     *
     * @throws ChangeRefused when Spotify refuses it as wrong or not allowed (400, 403, 404)
     */
    private function change(string $method, string $path, array $body): array
    {
        try {
            return $this->api->send($method, $path, $body);
        } catch (SpotifyRefused $refused) {
            throw self::asRefusedChange($refused);
        }
    }

    private static function asRefusedChange(SpotifyRefused $refused): ChangeRefused|SpotifyRefused
    {
        return \in_array($refused->status, [400, 403, 404], true) ? new ChangeRefused($refused->getMessage(), previous: $refused) : $refused;
    }

    /** @param array<string, mixed> $answer */
    private static function snapshotIn(array $answer): SnapshotId
    {
        return new SnapshotId(SpotifyJson::string($answer, 'snapshot_id'));
    }

    private static function itemsPath(PlaylistReference $playlist): string
    {
        return 'playlists/'.rawurlencode($playlist->externalId).'/items';
    }

    /**
     * The Spotify tracks among the entries, in order; local files, episodes, tracks Spotify took away and empty
     * entries apart at their positions, since each still takes one.
     *
     * @param array<string, int|string> $query
     */
    private function entries(string $path, array $query, string $key): SourceItems
    {
        $tracks = [];
        $otherEntries = [];
        foreach ($this->api->entries($path, $query) as $entry) {
            $track = null === $entry ? null : SpotifyTrackMapper::sourceTrack($entry, $key);
            if (null === $track) {
                $otherEntries[] = SpotifyTrackMapper::otherEntry($entry, new Position(\count($tracks) + \count($otherEntries)));
            } else {
                $tracks[] = $track;
            }
        }

        return new SourceItems($tracks, $otherEntries);
    }
}
