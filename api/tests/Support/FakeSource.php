<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Library\Infrastructure\Fake\FakeItem;
use App\Library\Infrastructure\Fake\FakeTrack;

/** Short ways to write the fake source's state in tests. */
final class FakeSource
{
    /** A track with plain defaults; the title is the id unless given. */
    public static function track(string $id, ?string $key = '8A', ?float $bpm = 110.0, ?string $isrc = null, ?string $title = null,
        string $artist = 'Ilse Dun', ?string $released = '2025-02'): FakeTrack
    {
        return new FakeTrack($id, $title ?? $id, [$artist], 200000, $isrc, $released, $key, $bpm);
    }

    /**
     * Items added at the same moment, unless an id is given as [id, addedAt].
     *
     * @param list<string|array{string, string|null}> $tracks
     *
     * @return list<FakeItem>
     */
    public static function items(array $tracks, ?string $addedAt = '2026-01-01T00:00:00+00:00'): array
    {
        return array_map(
            static fn (string|array $track): FakeItem => \is_string($track) ? new FakeItem($track, $addedAt) : new FakeItem($track[0], $track[1]),
            $tracks,
        );
    }
}
