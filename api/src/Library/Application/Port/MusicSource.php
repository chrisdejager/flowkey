<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\Playlist\PlaylistName;
use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\TrackReference;

/**
 * A source of the DJ's playlists, one adapter per source (phase 1: FakeMusicSource; phase 2: Spotify). Changes are
 * targeted: one track inserted, removed or moved, never a whole playlist (AGENTS.md, Domain constraints).
 */
interface MusicSource
{
    /**
     * One page of the current user's playlists in this source, in its order, from $offset on (0 = the first page); the
     * page says where the next one starts. A library read lists them page by page, one call each.
     */
    public function playlistPage(int $offset): SourcePlaylistPage;

    /**
     * The playlist's tracks in order, with their added at, and how many entries the source holds that are no track of
     * it (a local file, an episode, a track the source removed, an empty entry), left out of the tracks.
     *
     * @throws ItemsNotReadable for a playlist the DJ follows whose items the source keeps closed
     */
    public function items(PlaylistReference $playlist): SourceItems;

    /** @return list<SourceTrack> the current user's Liked songs, with their added at */
    public function likedSongs(): array;

    /**
     * Adds one track to the current user's Liked songs; one that is there already stays.
     *
     * @param \DateTimeImmutable $at the moment the DJ asked, which becomes its added at
     *
     * @return SourceTrack the track as the source names it, for the index
     *
     * @throws PermissionMissing when the DJ's login does not allow it
     * @throws ChangeRefused     when the source refuses it otherwise; nothing changed then
     */
    public function like(TrackReference $track, \DateTimeImmutable $at): SourceTrack;

    /** The playlist's current version in the source (Spotify's can be up to a minute old after a change). */
    public function snapshotOf(PlaylistReference $playlist): SnapshotId;

    /**
     * Makes an empty playlist of the DJ's with this name, at once and every time it is asked: another one may have the
     * same name. Who may see it is up to the source (on Spotify everyone: it makes them public).
     *
     * @throws ChangeRefused when the source refuses; there is no new playlist then
     */
    public function create(PlaylistName $name): CreatedPlaylist;

    /**
     * Inserts one track at a position (0 = first, the entry count = last); the entries from there on move one down.
     * Positions count every entry of the playlist in the source, other entries included.
     *
     * @return SnapshotId the playlist's new version
     *
     * @throws ChangeRefused when the source refuses; nothing changed then
     */
    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId;

    /**
     * Removes the one entry at a position, which must hold $track in the playlist version $expected; the entries after it
     * move one up. Never every copy of the track: a set can hold it twice. The source may not check $track and $expected
     * (Spotify does not), so the caller checks the playlist right before (PlaylistIndexSync::ensureCurrent).
     *
     * @return SnapshotId the playlist's new version
     *
     * @throws ChangeRefused when the source refuses; nothing changed then
     */
    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId;

    /**
     * Moves the one entry at $from so that it ends at $to; the entries in between move one place, and it keeps its added
     * at. Positions count every entry, as for insert. The source checks nothing but the positions, so the caller checks
     * the playlist right before (PlaylistIndexSync::ensureCurrent).
     *
     * @return SnapshotId the playlist's new version
     *
     * @throws ChangeRefused when the source refuses; nothing changed then
     */
    public function move(PlaylistReference $playlist, Position $from, Position $to): SnapshotId;
}
