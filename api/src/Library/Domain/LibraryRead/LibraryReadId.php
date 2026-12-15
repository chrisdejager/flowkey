<?php

declare(strict_types=1);

namespace App\Library\Domain\LibraryRead;

use App\Library\Domain\InvalidValue;
use App\Shared\Domain\Uuid;

/** Our id of a library read (a row of sync_run). Stringable for Doctrine's identity map. */
final readonly class LibraryReadId implements \Stringable
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidValue(\sprintf('A library read id is a lowercase UUID, got "%s".', $value));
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
