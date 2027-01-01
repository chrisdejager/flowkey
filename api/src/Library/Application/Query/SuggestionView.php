<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\BpmFactor;
use App\Library\Domain\Label\LabelTag;
use App\Library\Domain\Matching\Candidate;

/** One suggestion, as the UI shows it, with the source reference to insert and play it. */
final readonly class SuggestionView
{
    /**
     * @param string       $recordingId our id of the recording, for the DJ's BPM correction
     * @param list<string> $artists
     * @param float        $bpm       corrected by the DJ's factor (spec, US10)
     * @param float        $bpmFactor the DJ's BPM correction: 0.5 or 2, 1 when the DJ made none
     * @param string|null  $released  as precise as the source gives it: "2019", "2019-03" or "2019-03-15"; null when unknown
     * @param list<string> $labels    the names of its labels, in the DJ's label order
     */
    public function __construct(
        public string $recordingId,
        public string $title,
        public array $artists,
        public string $key,
        public float $bpm,
        public float $bpmFactor,
        public ?int $foundYear,
        public ?string $released,
        public int $durationMs,
        public string $source,
        public string $reference,
        public array $labels,
    ) {
    }

    public static function of(Candidate $candidate): self
    {
        return new self(
            $candidate->recording->toString(),
            $candidate->title,
            $candidate->artists,
            $candidate->key->toString(),
            $candidate->bpm->value,
            $candidate->bpmCorrection?->number() ?? BpmFactor::NONE,
            null === $candidate->foundOn ? null : (int) $candidate->foundOn->format('Y'),
            $candidate->released?->toSourceString(),
            $candidate->durationMs,
            $candidate->reference->source->value,
            $candidate->reference->externalId,
            array_map(static fn (LabelTag $tag): string => $tag->name, $candidate->labels),
        );
    }
}
