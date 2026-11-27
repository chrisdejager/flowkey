<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\Matching\Candidate;

/** One suggestion, as the UI shows it: years only, the source reference to insert and play it. */
final readonly class SuggestionView
{
    /**
     * @param list<string> $artists
     * @param list<string> $labels  the names of its labels, in her label order
     */
    public function __construct(
        public string $title,
        public array $artists,
        public string $key,
        public float $bpm,
        public ?int $foundYear,
        public ?int $releaseYear,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
    ) {
    }

    public static function of(Candidate $candidate): self
    {
        return new self(
            $candidate->title,
            $candidate->artists,
            $candidate->key->toString(),
            $candidate->bpm->value,
            null === $candidate->foundOn ? null : (int) $candidate->foundOn->format('Y'),
            $candidate->released?->year(),
            $candidate->durationMs,
            $candidate->reference->source->value,
            $candidate->reference->externalId,
            array_map(static fn (LabelTag $tag): string => $tag->name, $candidate->labels),
        );
    }
}
