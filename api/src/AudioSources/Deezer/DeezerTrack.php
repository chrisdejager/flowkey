<?php

declare(strict_types=1);

namespace App\AudioSources\Deezer;

/**
 * A track on Deezer that has a preview. The preview's URL is signed and short-lived: fetched right before the
 * analysis, never stored (one-way door 12). Its artists and duration are what a search hit is matched by
 * (DeezerPreviewFinder), its title is for the log: none and null when Deezer did not give them.
 */
final readonly class DeezerTrack
{
    /** @param list<string> $artists */
    public function __construct(public int $id, public string $preview, public array $artists = [], public ?int $durationMs = null, public ?string $title = null)
    {
        if ('' === $preview) {
            throw new \InvalidArgumentException(\sprintf('Deezer track %d has no preview.', $id));
        }
    }
}
