<?php

declare(strict_types=1);

namespace App\AudioSources;

use App\Library\Application\Port\RecordingLookup;
use App\Library\Domain\Source;

/**
 * What a source finds a recording by (Chris, phase 3 Gate 1): its ISRC, its artist and title, or its reference in one
 * music source. The chain hands a source only the recordings that have what it needs.
 */
final readonly class LookupField
{
    private function __construct(private string $kind, private ?Source $source)
    {
    }

    public static function isrc(): self
    {
        return new self('isrc', null);
    }

    public static function artistAndTitle(): self
    {
        return new self('artist_and_title', null);
    }

    public static function referenceIn(Source $source): self
    {
        return new self('reference', $source);
    }

    public function isIn(RecordingLookup $recording): bool
    {
        return match ($this->kind) {
            'isrc' => null !== $recording->isrc,
            'artist_and_title' => [] !== $recording->artists && '' !== $recording->title,
            default => $this->source === $recording->reference->source,
        };
    }
}
