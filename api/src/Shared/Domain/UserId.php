<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * The DJ a request or a library read is for. Every context uses it, so it lives here; who logs in with which source
 * account is the Account context's business.
 */
final readonly class UserId
{
    /** @param non-empty-string $value */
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

    /** @return non-empty-string */
    public function toString(): string
    {
        return $this->value;
    }

    /** Doctrine needs it for an id in a composite key (BpmCorrection): its identity map joins the parts as strings. */
    public function __toString(): string
    {
        return $this->value;
    }
}
