<?php

declare(strict_types=1);

namespace App\Library\Domain\Matching;

use App\Library\Domain\LabelId;

/**
 * The optional label filter (spec, Matching rules, filter 5): with no label chosen every candidate passes, with one
 * or more a candidate needs at least one of them, so a track without a label is dropped.
 */
final readonly class LabelFilter
{
    /** @param list<string> $ids the chosen label ids */
    private function __construct(private array $ids)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public static function of(LabelId ...$labels): self
    {
        return new self(array_values(array_unique(array_map(static fn (LabelId $label): string => $label->toString(), $labels))));
    }

    public function keeps(Candidate $candidate): bool
    {
        if ([] === $this->ids) {
            return true;
        }
        foreach ($candidate->labels as $tag) {
            if (\in_array($tag->id->toString(), $this->ids, true)) {
                return true;
            }
        }

        return false;
    }
}
