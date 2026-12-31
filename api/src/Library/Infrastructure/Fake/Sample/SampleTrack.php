<?php

declare(strict_types=1);

namespace App\Library\Infrastructure\Fake\Sample;

use App\Library\Infrastructure\Fake\FakeTrack;

/**
 * A made-up track while the library is built: what the fake source will hold of it (FakeTrack), plus what the builder
 * picks by: its rhythm, its energy, when it came out and whether the DJ loves it (a favourite comes back in more sets).
 */
final readonly class SampleTrack
{
    /**
     * @param list<string> $artists
     * @param int          $released     seconds since the epoch
     * @param string       $releasedText as Spotify writes it: "2019-03-15", now and then "2019" or "2019-03"
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $artists,
        public int $durationMs,
        public string $isrc,
        public int $released,
        public string $releasedText,
        public ?string $key,
        public ?float $bpm,
        public ?float $energy,
        public Rhythm $rhythm,
        public bool $favourite,
    ) {
    }

    /** Whether Spotify found a key for it (about 3% have no audio features at all). */
    public function hasFeatures(): bool
    {
        return null !== $this->key;
    }

    public function withoutBpm(): self
    {
        return new self($this->id, $this->title, $this->artists, $this->durationMs, $this->isrc, $this->released, $this->releasedText,
            $this->key, null, $this->energy, $this->rhythm, $this->favourite);
    }

    /** The same recording (title, artists, ISRC) under another Spotify id: another release of it. */
    public function twin(string $id, int $released, string $releasedText): self
    {
        return new self($id, $this->title, $this->artists, $this->durationMs, $this->isrc, $released, $releasedText,
            $this->key, $this->bpm, $this->energy, $this->rhythm, false);
    }

    public function toFakeTrack(): FakeTrack
    {
        return new FakeTrack($this->id, $this->title, $this->artists, $this->durationMs, $this->isrc, $this->releasedText, $this->key, $this->bpm);
    }
}
