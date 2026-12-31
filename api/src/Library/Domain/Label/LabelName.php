<?php

declare(strict_types=1);

namespace App\Library\Domain\Label;

/** What the DJ calls a label: trimmed, 1 to 40 characters. */
final readonly class LabelName
{
    public string $value;

    /** @throws InvalidLabelName */
    public function __construct(string $value)
    {
        $value = trim($value);
        if ('' === $value || mb_strlen($value) > 40) {
            throw new InvalidLabelName();
        }
        $this->value = $value;
    }
}
