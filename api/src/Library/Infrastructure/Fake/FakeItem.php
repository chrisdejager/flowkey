<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

/** One entry of a playlist or of Liked songs in the fake source: which track, and when she added it. */
final readonly class FakeItem
{
    /** @param string|null $addedAt ISO 8601 (DATE_ATOM), null when the export has none */
    public function __construct(public string $track, public ?string $addedAt = null)
    {
    }
}
