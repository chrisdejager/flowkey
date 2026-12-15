<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\PlaylistReference;
use App\Library\Domain\Position;
use App\Library\Domain\SnapshotId;
use App\Library\Domain\TrackReference;

/**
 * A source of the DJ's playlists, one adapter per source (phase 1: FakeMusicSource; phase 2: Spotify). Changes are
 * targeted: one track at a position, never a whole playlist (AGENTS.md, Domain constraints).
 */
interface MusicSource
{
    /** @return list<SourcePlaylist> every playlist of the current user in this source */
    public function playlists(): array;

    /**
     * @return list<SourceTrack> the playlist's items in order, with their added at; empty when the items are not known
     *
     * @throws ItemsNotReadable for a playlist she follows whose items the source keeps closed
     */
    public function items(PlaylistReference $playlist): array;

    /** @return list<SourceTrack> the current user's Liked songs, with their added at */
    public function likedSongs(): array;

    /** The playlist's current version in the source. */
    public function snapshotOf(PlaylistReference $playlist): SnapshotId;

    /**
     * Inserts one track at a position (0 = first, the item count = last); the items from there on move one down.
     *
     * @return SnapshotId the playlist's new version
     *
     * @throws ChangeRefused when the source refuses; nothing changed then
     */
    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId;

    /**
     * Removes the one item at a position, which must hold $track in the playlist version $expected; the items after it
     * move one up. Never every copy of the track: a set can hold it twice.
     *
     * @return SnapshotId the playlist's new version
     *
     * @throws ChangeRefused when the source refuses; nothing changed then
     */
    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId;
}
