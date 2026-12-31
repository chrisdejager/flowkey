<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Correct a recording's BPM for the DJ's (POST /api/commands/correct-bpm): a factor of 0.5 or 2 times the provider's
 * BPM, or 1 to take the correction away. Setting a factor is idempotent, so a retry is a no-op.
 */
final readonly class CorrectBpm
{
    public function __construct(public string $recordingId, public float $factor)
    {
    }
}
