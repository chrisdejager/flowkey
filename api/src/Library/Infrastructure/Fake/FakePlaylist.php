<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** A playlist in the fake source's state: what Spotify would hold for it. */
final readonly class FakePlaylist
{
    /** @param list<string> $tracks the source's track ids, in playlist order, duplicates kept */
    public function __construct(
        public string $id,
        public string $name,
        public bool $editable,
        public string $snapshot,
        public array $tracks,
    ) {
    }
}
