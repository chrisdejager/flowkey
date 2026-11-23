<?php

declare(strict_types=1);

namespace App\Library\Domain;

use App\Shared\Domain\Uuid;

/** The DJ whose library it is. Phase 1 has one, seeded (SeededCurrentUser). */
final readonly class UserId
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidValue(\sprintf('A user id is a lowercase UUID, got "%s".', $value));
        }

        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }
}
