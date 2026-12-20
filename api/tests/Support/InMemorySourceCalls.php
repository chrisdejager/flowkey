<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Infrastructure\SourceCalls;

/** SourceCalls in memory, for unit tests (DbalSourceCalls is tested against the database). */
final class InMemorySourceCalls implements SourceCalls
{
    /** @var list<\DateTimeImmutable> */
    public array $calls = [];
    /** The database fails: record throws. */
    public bool $broken = false;

    public function record(\DateTimeImmutable $at, \DateTimeImmutable $forgetBefore, int $calls = 1): void
    {
        if ($this->broken) {
            throw new \RuntimeException('The calls cannot be recorded.');
        }
        $this->calls = array_values(array_filter($this->calls, static fn (\DateTimeImmutable $call): bool => $call > $forgetBefore));
        for ($i = 0; $i < $calls; ++$i) {
            $this->calls[] = $at;
        }
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        return \count($this->since($since));
    }

    public function newestSince(\DateTimeImmutable $since, int $n): ?\DateTimeImmutable
    {
        $calls = $this->since($since);
        rsort($calls);

        return $calls[$n - 1] ?? null;
    }

    public function forgetAll(): void
    {
        $this->calls = [];
    }

    /** @return list<\DateTimeImmutable> */
    private function since(\DateTimeImmutable $since): array
    {
        return array_values(array_filter($this->calls, static fn (\DateTimeImmutable $call): bool => $call > $since));
    }
}
