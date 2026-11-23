<?php

declare(strict_types=1);

namespace App\Library\Domain;

use App\Shared\Domain\Uuid;

/**
 * Our own id of an indexed playlist, never a source's id (that is the PlaylistReference). Stringable because Doctrine's
 * identity map keys entities by their id as a string.
 */
final readonly class PlaylistId implements \Stringable
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidValue(\sprintf('A playlist id is a lowercase UUID, got "%s".', $value));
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
