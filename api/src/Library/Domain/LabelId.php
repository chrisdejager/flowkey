<?php

declare(strict_types=1);

namespace App\Library\Domain;

use App\Shared\Domain\Uuid;

/**
 * Our id of one of the DJ's labels, made by the client so that a retried create is a no-op. Stringable because
 * Doctrine's identity map keys entities by their id as a string.
 */
final readonly class LabelId implements \Stringable
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidValue(\sprintf('A label id is a lowercase UUID, got "%s".', $value));
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
