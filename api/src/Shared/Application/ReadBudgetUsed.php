<?php

declare(strict_types=1);

namespace App\Shared\Application;

/**
 * A library read's call is not sent: the calls to the source in the last 24 hours have reached the reads' ceiling
 * (Shared\Infrastructure\CallBudget), so the rest of the source's daily quota stays free for the DJ's own actions. Not
 * a refusal by the source: $retryAt is when enough counted calls have left the window for the read to call again. A
 * read waits for it as for a busy source (ReadLibraryHandler), and says why (LibraryRead's wait reason `budget`).
 */
final class ReadBudgetUsed extends SourceBusy
{
    public function __construct(int $retryAfterSeconds, \DateTimeImmutable $retryAt, string $message)
    {
        parent::__construct($retryAfterSeconds, $message, retryAt: $retryAt);
    }
}
