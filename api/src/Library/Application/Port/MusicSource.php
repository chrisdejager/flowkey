<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

/**
 * A source of the DJ's playlists, one adapter per source (phase 1: FakeMusicSource; phase 2: Spotify). Later slices
 * add the items, Liked songs and the targeted changes (program design, Types & signatures).
 */
interface MusicSource
{
    /** @return list<SourcePlaylist> every playlist of the current user in this source */
    public function playlists(): array;
}
