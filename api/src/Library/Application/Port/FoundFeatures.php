<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\Bpm;
use App\Library\Domain\CamelotKey;

/**
 * The key and BPM found for one recording, each with the source that found it (its origin, e.g. `fake`). One source
 * may find the key and another the BPM; a value comes with its origin, and only a value has one. At least one is
 * found: a recording with neither is not found.
 */
final readonly class FoundFeatures
{
    public function __construct(public ?CamelotKey $key, public ?string $keyOrigin, public ?Bpm $bpm, public ?string $bpmOrigin)
    {
        if ((null === $key) !== (null === $keyOrigin) || (null === $bpm) !== (null === $bpmOrigin)) {
            throw new \InvalidArgumentException('A found key or BPM comes with its origin, and only a found one has one.');
        }
        if (null === $key && null === $bpm) {
            throw new \InvalidArgumentException('Found means a key or a BPM: a recording with neither is not found.');
        }
    }

    public static function from(AudioFeatures $features, string $origin): self
    {
        return new self($features->key, null === $features->key ? null : $origin, $features->bpm, null === $features->bpm ? null : $origin);
    }

    /** Both key and BPM are known: no other source is asked. */
    public function complete(): bool
    {
        return null !== $this->key && null !== $this->bpm;
    }

    /** What another source found fills in what is still missing; a value found before is never overwritten. */
    public function withMissingFrom(AudioFeatures $features, string $origin): self
    {
        $other = self::from($features, $origin);

        return new self($this->key ?? $other->key, $this->keyOrigin ?? $other->keyOrigin, $this->bpm ?? $other->bpm, $this->bpmOrigin ?? $other->bpmOrigin);
    }
}
