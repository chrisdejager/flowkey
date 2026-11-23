<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\PlaylistReference;

/**
 * A source of the DJ's playlists, one adapter per source (phase 1: FakeMusicSource; phase 2: Spotify). The targeted
 * changes (insert, remove) follow with the slices that use them (program design, Types & signatures).
 */
interface MusicSource
{
    /** @return list<SourcePlaylist> every playlist of the current user in this source */
    public function playlists(): array;

    /** @return list<SourceTrack> the playlist's items in order, with their added at; empty when the items are not known */
    public function items(PlaylistReference $playlist): array;

    /** @return list<SourceTrack> the current user's Liked songs, with their added at */
    public function likedSongs(): array;
}
