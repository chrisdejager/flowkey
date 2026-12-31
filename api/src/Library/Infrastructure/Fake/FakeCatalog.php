<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake;

use App\Library\Domain\Source;

/**
 * What the fake source says about one of its tracks, in the DJ's library or not: title, artists and duration, as
 * Spotify names what plays. The fake player asks it (FakePlayer's $catalog), wired as a closure in services.yaml, so
 * neither context names the other.
 */
final readonly class FakeCatalog
{
    public function __construct(private FakeSourceStore $store)
    {
    }

    /** @return array{title: string, artists: list<string>, durationMs: int}|null null: no track of the fake source */
    public function __invoke(string $source, string $externalId): ?array
    {
        $state = $this->store->load();
        if (Source::Fake->value !== $source || !$state->hasTrack($externalId)) {
            return null;
        }
        $track = $state->track($externalId);

        return ['title' => $track->title, 'artists' => $track->artists, 'durationMs' => $track->durationMs];
    }
}
