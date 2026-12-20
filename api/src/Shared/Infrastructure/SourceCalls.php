<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

/**
 * The calls sent to the music source, one moment each, shared by every process (DbalSourceCalls: table source_call).
 * CallBudget keeps its 24-hour window over them.
 */
interface SourceCalls
{
    /** $calls calls sent at $at; calls at $forgetBefore or earlier are no longer needed and may go. */
    public function record(\DateTimeImmutable $at, \DateTimeImmutable $forgetBefore, int $calls = 1): void;

    /** How many calls were sent after $since. */
    public function countSince(\DateTimeImmutable $since): int;

    /** When the $n-th newest call after $since was sent (1: the newest); null when fewer were. */
    public function newestSince(\DateTimeImmutable $since, int $n): ?\DateTimeImmutable;

    /** Forgets every call: the fake source starts over (flowkey:fake-source:seed), its calls too. */
    public function forgetAll(): void;
}
