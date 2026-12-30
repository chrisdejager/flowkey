<?php

declare(strict_types=1);

namespace App\Library\Domain;

/** A key in Camelot notation: 1 to 12 on the wheel, A for minor, B for major (spec, Matching rules). */
final readonly class CamelotKey
{
    private function __construct(private int $number, private bool $minor)
    {
    }

    public static function fromString(string $code): self
    {
        if (1 !== preg_match('/^(?<number>1[0-2]|[1-9])(?<letter>[AB])$/D', $code, $parts)) {
            throw new InvalidValue(\sprintf('A Camelot code is 1 to 12 plus A or B, got "%s".', $code));
        }

        return new self((int) $parts['number'], 'A' === $parts['letter']);
    }

    public function number(): int
    {
        return $this->number;
    }

    public function isMinor(): bool
    {
        return $this->minor;
    }

    /**
     * The keys a match may have: the same code, one step down and up the wheel (12 borders 1) and the same number with
     * the other letter. For 8A: 8A, 7A, 9A, 8B.
     *
     * @return list<CamelotKey>
     */
    public function neighbours(): array
    {
        return [
            $this,
            new self(($this->number + 10) % 12 + 1, $this->minor),
            new self($this->number % 12 + 1, $this->minor),
            new self($this->number, !$this->minor),
        ];
    }

    public function toString(): string
    {
        return $this->number.($this->minor ? 'A' : 'B');
    }
}
